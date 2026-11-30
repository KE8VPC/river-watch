# River Watch 0.5.5

Independent PHP / SQLite application. No MySQL, OPSHUB, paid dependency, bundled runtime or Windows launcher is required by this web package. Manual gauges, retained readings, dashboards and SITREPs work without USGS connectivity. USGS searches/ingestion require outbound HTTPS from the PHP server. Camera feeds require connectivity from each viewer's browser.

## What is included

- Multiple configurable dashboards: semicircular indicator, history graph, latest-reading and camera tiles; move/resize, mobile layout, fullscreen and automatic refresh. Current level and trend remain centered beneath the indicator pivot.
- Dashboard deletion with name confirmation and a last-dashboard guard. Deletion removes only a layout; gauges/readings remain.
- Manual feet/inches readings with timestamp/observer; explicitly mapped CSV history import; retained measurement units and references.
- USGS station-number discovery plus bounded name/state/bounding-box search and available continuous measurement selection.
- Gauge renaming, manual reference editing, reversible archiving/restoring, and configurable warning/critical/stale rules. Archiving pauses new readings/imports and provider polling, while history and previously issued reports remain.
- History by date range and reference, 100-row paging, peak-preserving graph sampling for large ranges, and streamed CSV export of every matching reading.
- Flood events with active/monitoring/closed status; successive numbered draft/final SITREPs; fixed gauge/graph snapshots; timed camera observations; private image attachments; printable/PDF-friendly output; JSON report export.
- Local status-change/SITREP notifications, acknowledgement, scheduler health, runtime diagnostics, and retained audit records.
- A root `index.php` redirect and Apache directory protections, in addition to the preferred private-storage layout.

## New web installation

Requires PHP **8.2+**, PDO SQLite with SQLite **3.25+** (window functions), sessions, JSON, SimpleXML, mbstring, GD and OpenSSL. Enable cURL for USGS HTTPS. PHP must be able to write the private `data/` folder. No Composer or browser build is needed.

1. Extract the ZIP and upload the application directory.
2. Prefer setting the website's document root to **public/**. Keep **app/**, **bin/**, **tests/** and **data/** outside the served document root.
3. If installing under a served subfolder such as `/river/`, the included root `index.php` redirects to `public/`. On Apache, upload the root and directory `.htaccess` files as well; they deny web access to private folders. On other web servers, configure equivalent access restrictions or use the preferred public-only document root. A redirect alone is not storage protection.
4. Use HTTPS and complete initial password setup privately before opening access. Accounts support admin, editor, reviewer and view-only roles, assigned to an agency.
5. Open the site, create your first administrator username and password of at least 12 characters, and add your gauges. The package contains no database, credentials, real agency records or sample event data.

If your host uses `public_html`, place the contents of `public/` there and `app/` and `data/` beside it. This sibling arrangement works with the existing include paths. For another arrangement, update `dirname(__DIR__)` includes consistently in `api.php`, `report.php`, and `attachment.php`.

Optionally set `RIVER_DATA_DIR` to an absolute private storage directory; use the same value for web PHP and the scheduled CLI worker. SQLite files, attachment images and worker locks are kept there. New directories use restricted permissions. Never expose the data directory as a static web folder.

## Upgrade an existing installation

Read **UPGRADE.md**. Back up the complete private data folder, pause the scheduled worker, and replace the source as a complete set. **Preserve the existing data folder and SQLite/WAL files.** An additive, transactional migration runs automatically: it adds gauge archiving and the events/reports/notifications tables, while retaining all current gauges, readings and dashboards. Existing reports and image files must also be backed up on subsequent upgrades.

Frontend assets use versioned URLs (`?v=0.5.0`) to reduce stale-script problems after upload. Reload the browser once the complete update is deployed. Do not mix old/new PHP or JavaScript files.

## Flood event and SITREP workflow

1. Open **Flood events & SITREPs** and create an event with a name, affected area, start time, description and status.
2. Choose **New SITREP**. Enter preparer, reporting period, summary, changes, impacts (roads/structures/utilities/evacuations), response actions, deployed resources, outstanding needs, next steps and optional next-update time.
3. Select gauges. Add camera observations with a URL, observation time, observer and written observation. You can choose a camera already on a dashboard.
4. **Save draft**. Upload saved camera images or field photographs to that draft if useful. JPEG/PNG/WebP, maximum 1 MB each, 20 per report. Images are private; there is no automatic server fetch of camera pictures, no video recording and no attachment email distribution.
5. Open the preview and review the report, including uncertainty. A draft preview uses current stored data and event details; it is not issued.
6. **Finalize SITREP** after confirmation. The report text, event details, chosen gauges, threshold settings, observations at or before period end, calculated trends/status as of period end, graphs, camera observations and attachment metadata are frozen. New gauge readings or event edits do not alter it. Database triggers also prevent updates/deletion of final reports.
7. Use **Preview / Print / Save PDF** and the browser's Save as PDF option, or download the report JSON. A server-generated PDF download is also available using bundled Dompdf. Report dates are shown in UTC; entry forms and dashboard dates use the viewer's device timezone.

Draft saves require the expected version, so a second operator cannot silently overwrite another saved change. Attachment uploads also advance the version. Save unsaved text before uploading or finalizing. Corrections and updates to a final report require a new SITREP number; final reports are not reopened. Events can be marked closed without deleting reports.

Saved camera URLs remain live links. Only uploaded images are retained static images. Image upload time is not proof of capture time: put the actual capture/observation time in the camera observation or report narrative. Images are served only to signed-in operators and checked against their saved SHA-256 digest.

## Readings, trends and history

Manual gauges require a local reference/datum description. Enter whole feet with additional inches from 0 to less than 12, or decimal feet with the inches field blank. Negative whole feet apply their sign to inches; use decimal feet for negative readings between zero and −1 foot. Retained timestamps are UTC. CSV timestamps must include an ISO timezone. Future readings more than five minutes ahead are rejected.

Thresholds use the gauge's native units and are ordered: display minimum < yellow warning < red critical < display maximum. High values are red. They are local rules, not official flood categories or evacuation guidance. Stale/no-data tiles remain explicit; stale data do not present a current trend. Out-of-display-range values are shown accurately with the indicator needle clamped.

Trends compare only one gauge/unit/reference. The comparison is nearest one hour before the latest reading, with a valid gap of 15 minutes–6 hours; the actual period and amount/rate are shown. Steady is below 0.001 native units/hour. Provider quality flags are retained. USGS series IDs serve as reference identity; the worker detects metadata changes and separates subsequent readings into distinct references. Historical backfills use an explicitly unverified historical reference. No numeric datum conversion is invented.

Dashboard graphs show the latest 1,000 compatible readings. **History & export** browses any retained date range and unit/reference, including readings from earlier manual references. Graphs over 1,000 readings preserve bucket minima/maxima, so brief peaks remain visible; tabular paging and CSV contain the actual observations. A sampled graph does not mean readings were deleted. SITREP graphs use up to 600 sampled points per gauge, with counts and sampling disclosure.

Changing a manual reference does not convert or reassign prior readings. Those remain available under the old reference. Archived gauges can still be displayed by existing dashboard tiles (marked archived), browsed in history and included in reports; new dashboard gauge selections omit them until restored.

CSV import accepts comma-separated UTF-8 with a header, up to 1 MB / 5,000 rows per import. Preview and explicitly map time/feet/optional inches/observer; validate before commit. An invalid row blocks the whole transaction. Duplicates (gauge/time/unit/reference) retain the original. Exported text cells are protected against spreadsheet formula interpretation.

## USGS discovery and efficiency

Enter an exact station number with its leading zeros, or search by station-name text, full state name (e.g. Ohio), and/or west,south,east,north geographic bounds. Name search includes common capitalizations. Searches and provider responses are bounded at 1,000 features; a paginated/oversized response raises a narrowing message instead of silently saving a partial result. Select a result to discover its continuous `Points` measurements; each selected series is a separate gauge in its original unit.

Uses USGS OGC API v1. Requests are cached for five minutes, have 5-second connection/20-second overall time limits, a 4 MB response limit, and HTTP 429 backoff. Provider failure retains saved readings. Adding a gauge or the settings backfill fetches the latest six hours. More extensive provider backfill is not included; CSV/manual history and retained local archive browsing are separate features.

Official API and query guidance: https://api.waterdata.usgs.gov/docs/ogcapi/ and https://api.waterdata.usgs.gov/docs/ogcapi/complex-queries . Set an optional `USGS_API_KEY` in the server/worker environment if you have one; none is included.

## Scheduled updates and local alerts

Schedule the private CLI poller every ten minutes using your host's scheduler. It updates up to eight active USGS gauges in oldest-check order, applies each gauge's five-minute polling limit, evaluates local status changes. An exclusive worker lock prevents overlapping runs. Larger gauge lists rotate across runs; evaluate whether the resulting coverage interval matches your stale settings. The web dashboard can still poll while visible, but scheduler operation does not require an open page.

Example command (replace the path and use your host's PHP 8.2+ CLI executable):

```
php /absolute/path/river-watch/bin/poll.php
```

A standard cron schedule is `*/10 * * * *`. Send its output to a private log and monitor exit status. Set `RIVER_DATA_DIR` identically in web and CLI environments. PHP CLI can use a different version/extension configuration from hosted PHP: verify PDO SQLite and cURL in both. No host scheduled task is installed automatically by this ZIP.

**Alerts & scheduler** shows last worker start/finish, stale-worker warning after 15 minutes, errors, database/runtime support, local status-change notices and the delivery queue. Browser refresh time is not a scheduler-health confirmation. Local notifications cover warning/critical/stale/no-data transitions and recovery, plus report finalization. Unchanged states are not repeated. Acknowledgement marks only the notice, never changes a gauge or report. Every initial non-normal state is recorded; initial normal is used as the baseline.

## Notifications

Gauge status changes and finalized SITREPs appear in the local alert inbox. Webhook delivery has been removed in 0.5.3. Legacy queue records remain stored but are not processed or exposed by the API; old webhook environment variables/settings have no effect. Replace all matching source files together during an eventual upgrade.

SMTP continues to support account invitations and password recovery. Email delivery of gauge/SITREP alerts is a possible future feature and is not implemented.

## Backup and validation

Back up SQLite using its backup facility, or stop PHP/worker writes and copy the full private data directory, including WAL files and the attachments directory. Protect those backups as operational data. Read **VALIDATION.md** for exactly what was checked; **ROADMAP.md** distinguishes implemented capability from remaining acceptance gates.

Run `php tests/check.php` and `php tests/operations.php` with PDO SQLite enabled. Both use separate temporary synthetic databases. The source is MIT licensed (`LICENSE`). No third-party runtime is bundled. OPSHUB remains separate and unmodified.


## Delete duplicates and select sensors (0.2.1)

In Gauges & readings, select the precise gauge by measurement, unit and ID under Gauge settings. Delete gauge permanently requires typing DELETE followed by its ID; it removes its readings and tiles from every dashboard. Gauges used by a SITREP cannot be deleted; archive them instead. Deletion cannot be undone without a backup. Existing duplicate gauges are not removed automatically.

Use Add another sensor from this station to discover available measurements, or enter the station number and Discover measurements. Choose flow/discharge or gage height in Sensor / measurement; add each as a separate gauge. Gage height is water level relative to its datum, not necessarily channel depth. Units and thresholds belong to each sensor. The same station/series cannot be added twice; an archived matching sensor must be restored. Existing readings are never reassigned to another sensor.

## Updating without cron

The signed-in visible dashboard already polls using its Refresh interval. Hidden tabs pause polling; browser throttling, sleep and closing the page prevent dependable unattended updates. Provider requests remain limited to once per five minutes per gauge, regardless of display refresh.

For reliable unattended updates without cron, an always-running managed process can invoke bin/poll.php every ten minutes, or a machine with access to the installation can use its OS task scheduler. Shared PHP hosting still requires a supported scheduling mechanism. An external scheduler would require a separately secured remote worker endpoint; this release does not expose one. Gauge-status changes and finalized-report notices are recorded locally; account invitation and recovery emails are handled by the scheduled worker when SMTP is configured.


## CoCoRaHS daily rainfall (0.3.0)

Enable PHP SimpleXML in addition to PDO SQLite and cURL. Open CoCoRaHS rainfall, enter a state and CoCoRaHS county code, then Add / enable region and Check export. Use station ID components, not a guessed county abbreviation: OH-AZ-19 uses state OH, county AZ. OH/AZ are form defaults only; installation does not automatically add a region or contact CoCoRaHS.

This uses the same date-coded public daily XML export as OPSHUB, without any OPSHUB dependency or observer credentials. Each request fetches the last ten UTC calendar dates. Saved daily observations persist, and revised payloads retain their previous versions. Failure or an empty feed does not delete history. No multi-day/significant-weather feed, automatic coverage totals, rain-triggered alert rules or provider-history backfill is included.

Region checks are limited to once per 30 minutes, including failures. Visible signed-in dashboard polling and bin/poll.php each process one enabled region, rotating oldest-check first. Up to ten regions are supported; the effective interval depends on dashboard/worker frequency and region count. Pause disables automatic checking; Check export is an explicit manual request subject to the same limit. No scheduler is installed automatically.

Station cards show daily rain/melted precipitation, observation time and an older-than-48-hours marker. Rainfall history includes new snow and snow on ground. All amounts are inches; trace and missing values remain distinct. Observation times arrive in GMT and display in device time, while reports use UTC. CoCoRaHS observation dates mark report ends; this app does not infer accumulation start times or sum daily observations into unverified period totals. These are volunteer daily reports, not continuous river-depth sensors.

Select stations using Select for SITREPs (maximum 50), then check Include selected CoCoRaHS stations in a draft SITREP. The selected stations and retained observations whose end timestamps fall within the reporting period are captured at finalization, including explicit missing coverage and a 1,000-observation/station display limit. Future imports/revisions cannot alter a finalized snapshot. Rainfall history displays up to 1,000 rows; Download full rainfall CSV streams all retained rows in the selected range and preserves T/NA raw values.

The public XML source is https://data.cocorahs.org/export/exportreports.aspx with ReportType=Daily, Format=XML, State, County, StartDate, EndDate and TimesInGMT=True. CoCoRaHS source attribution is included in the interface, CSV and SITREP. No paid service is required. This public export is separate from the newer Web API landing page. Live access was verified on October 14, 2026; future service availability remains provider-dependent.


## CoCoRaHS dashboard tiles (0.3.1)

Import a CoCoRaHS region first. In Monitor, enable Edit layout, choose CoCoRaHS latest rainfall or CoCoRaHS rainfall history, select a station, then Add tile and Save layout. Station selection here is independent of Select for SITREPs. Rainfall tiles use the existing layout, move/drag, width/height, remove, multiple-dashboard and fullscreen controls alongside river gauges and cameras.

Latest rainfall shows the latest daily reported amount in inches and observation time. History shows up to 30 retained daily reports as bars, loaded after saving/refreshing the layout. T marks trace and ? marks a missing value; neither is plotted as numeric zero. Bars are equally spaced reports, not a continuous time axis, and missing days are not filled with zero. Reports older than 48 hours are marked stale; paused regions and provider errors remain visible. Rainfall has no river rising/falling trend or river threshold category. Removing a rainfall tile only changes its dashboard layout; station data and reports remain.


## Event and SITREP save feedback (0.3.2)

Save event and Save draft remain explicit actions; there is no background autosave. Successful saves display an inline time stamp, and rejected requests display Not saved with the returned reason beside the relevant form. The save button is disabled while that request runs.

The tab remembers the selected event ID and last opened/saved report ID for each event in sessionStorage. After reload it reopens those saved records. A fresh tab selects the latest available event by default; choose New event to start a separate event. Existing reports remain selectable in the event report list. Only IDs are stored in browser session storage, not report text. This restores saved records, not unsaved text. Event selection responses that arrive after choosing another event are discarded. A save requests fresh event data even if a routine refresh is already underway.


## Report personalization (0.3.3)

Open Flood events & SITREPs and expand Report personalization — agency and logo. Set the agency name, department/subtitle, report title, contact line and optional footer. Upload a PNG, JPEG or WebP logo up to 500 KB (maximum 4000 pixels on either side and 10 million total pixels); transparent PNG works well. Save report personalization, then open a draft preview. Fields are installation-wide defaults, not separate per-user/per-event agency profiles. No automatic logo design or externally hosted logo URL is required.

Logo proportions are preserved in the report header and print stylesheet. Draft previews use current settings. Finalization freezes agency text and immutable logo identity in the report snapshot. Replacing/removing a logo affects drafts and future finalizations; issued reports retain their original text/logo. Existing finals issued before this feature remain unbranded. To correct an issued report, create a new SITREP.

Logos are stored privately in RIVER_DATA_DIR/branding (or data/branding), require operator sign-in to retrieve and are checked by SHA-256. Older versions are retained for issued reports. Include the branding directory in backups along with SQLite and attachments; do not delete old logo files manually. The deployment ZIP contains no logo or agency data from tests. Brand settings are stored in the existing settings table, so no schema upgrade is needed. Preview and browser PDF printing should be accepted with your actual agency logo after deployment.


## Event audit (0.3.4)

Open the Event audit tab to review saved event changes, SITREP draft saves, finalizations and image additions. Filter by event, action and optional device-time start/end; click Load audit. Entries are newest first, paginated at 50 per page. Expand Recorded details for retained metadata. Reload the audit after new activity to refresh it. There are no edit/delete controls in this view.

New event entries record created/updated status, changed field names and previous/current event status. New report entries retain event identity/name, report number/version and entered preparer where applicable; image additions record attachment identity and SHA-256. Event writes and their audit records commit together. Existing event.saved and sitrep records are linked using their original IDs without rewriting historical entries; old records cannot show details that were never captured. Full prior narrative text, unsaved edits and failed requests are not reconstructed or represented as successful saves.

New audit entries identify the authenticated account separately from the entered report preparer. Older shared-login/background entries can lack account identity. This application-level history is not a tamper-evident ledger against someone who can modify the database. Unrelated gauge/dashboard/settings actions remain outside this event-focused view. Existing database backups include the audit table. SQLite JSON functions are used to resolve historical audit metadata (available in the tested SQLite 3.45.1+ environments).


## Individual accounts and roles (0.4.0)

Existing installations automatically migrate the previous installation password hash into username **admin**, display name Installation administrator. Sign in with admin and your existing password; all previous shared-login sessions must sign in again. The old shared-password setting is removed and is not accepted as a fallback. Gauges, dashboards, history, reports, logo files and other data remain in place. A fresh installation asks for its first admin username/password before allowing access.

Admins use the header Account & users control to create accounts, edit display names/usernames, choose admin, editor, reviewer or viewer, disable/enable accounts and set initial/reset passwords for other users. Usernames are case-insensitive ASCII letters/numbers/dot/underscore/hyphen, 3–64 characters. Passwords require at least 12 characters (maximum 72 bytes with the current bcrypt default); whitespace is preserved. Disabling retains account/audit history. The last enabled admin cannot be disabled or demoted. Admins can also manage all application data and configuration.

View-only accounts can only view the primary/default dashboard. Primary means the oldest remaining saved dashboard (lowest ID), normally the original Main dashboard; renaming does not change its identity. They cannot choose another dashboard, open alerts/audits/history/reports, export data, manage accounts, change passwords or change any installation data. Admins manage/reset viewer credentials. Navigation and dashboard/refresh controls are hidden. Fullscreen and sign-out remain available. The page reloads its saved dashboard data automatically every five minutes (300 seconds), subject to browser scheduling. Visible history graphs already configured on the primary dashboard remain viewable; the separate history/export routes are blocked.

The viewer state response includes only that dashboard and the gauges/rainfall stations its tiles reference. Compact/latest tiles do not receive history; dashboard graph tiles receive their plotting points. Alternative dashboards and unrelated station/gauge data are excluded server-side, regardless of requested dashboard parameters. Direct report HTML/JSON, attachment/logo, alert, audit and history/export routes are admin-only. A one-time viewer-policy update revokes existing viewer sessions so users sign in under the new restrictions.

All API actions are checked server-side. Unlisted actions default to admin-only. Printing, JSON/CSV export, attachment and logo routes validate the current named account. Password reset, role change, disabling and re-enabling advance an account session version; existing sessions are rejected on their next request. Admin own-password changes keep the changing session and revoke other sessions. Login rotates session identity and CSRF; ten failed attempts lock the account for five minutes. An admin save clears that account's failed-login lock. No passwords/hashes are returned in user lists or audit records. Successful named actions add an account snapshot to audit metadata; historical records are not retroactively attributed.

View-only pages refresh saved primary-dashboard state every five minutes without contacting providers. For automatic USGS/CoCoRaHS ingestion with only viewers online, run the existing scheduled worker or keep an admin dashboard polling. Camera feeds continue loading directly in viewers' browsers as before. SMTP invitations, email password recovery, agency permissions are available; see the 0.5.0 setup below.

**Upgrade/rollback:** back up SQLite and all private files and deploy matching source together. After authentication migration, do not downgrade source alone: old source would no longer find the shared-password setting. Roll back with the matching stopped-write pre-upgrade database and source, preserving/reconciling any later operational records separately. Keep at least two trusted admin accounts for administrative continuity.

The previous main-page footer text about independent PHP/SQLite, OPSHUB and webhook defaults has been removed for every role. The report footer/personalization feature is unchanged.

## Event and SITREP workflow in 0.4.2

1. Sign in as an administrator and open Flood events & SITREPs. Find event searches all retained events by name, location or status, including Closed events. The former 200-event limit has been removed. The currently selected event remains visible while searching.
2. Choose New event, enter its details and Save event. Then choose New SITREP, enter the preparer, reporting period and narrative, and Save draft. Save event edits separately before issuing a report.
3. Add any images to the saved draft. Preview / Print / Save PDF shows the saved content. Choose Review & finalize, read the confirmation, and type the requested phrase. A situation summary is required. The screen reports success only after the server confirms finalization. Unsaved event/report edits must be saved first; a stale draft must be reloaded. Finalization is the administrator's approval/issue step; there is no separate approval queue or reviewer role.
4. Delete draft removes a mistaken draft from normal lists. Delete event does the same for an event that has no issued SITREPs, retaining its child drafts. Both require a reason and typed confirmation. Show deleted events / drafts exposes recovery controls. Restore the event before restoring or changing a child draft. Records, private attachments, IDs, numbering and audit entries are retained; deletion is recoverable, not a storage purge.
5. An event with issued SITREPs must be marked Closed instead of deleted. Withdraw issued report records a reason and marks future previews and JSON exports as withdrawn while preserving the original frozen content. Withdrawal cannot be undone; issue a new corrected SITREP. Already downloaded PDFs or delivered notices cannot be recalled. Previously delivered or downloaded notices remain external copies.
6. Event audit includes deletion, restoration and withdrawal, with the account and reason. These controls and report history remain administrator-only. View-only accounts retain the primary dashboard only and saved-data refresh every five minutes.

Upgrade app/ and public/ together and preserve the complete existing private data folder. The first request creates an additive lifecycle metadata table; it does not remove existing events or reports. Older source versions do not understand deletion/withdrawal metadata, so source-only downgrade is unsafe. Use the full pre-upgrade backup if rollback is necessary.

## Dashboard control layout (0.4.3)

Dashboard selection and management, layout editing, and refresh now appear in separate aligned groups. The toolbar wraps by group on smaller screens and stacks into consistent rows on phones. Viewer accounts still have no dashboard or refresh controls. Deploy matching public files; versioned assets use ?v=0.5.0. No data migration is required.

## Event control layout (0.4.4)

Event search and selection share an aligned toolbar with the deleted-record filter and event actions. Inputs and buttons use consistent heights; narrow layouts wrap into tidy rows. The collapsed report personalization section is more compact. Existing search, recovery and event permissions are unchanged. No database migration is required.


## 0.5.0 setup and operating limits

Read **CRON-DREAMHOST.md** for the ten-minute background schedule. In **Alerts & scheduler → Data services**, copy the deployed installation's command. The CLI worker processes every agency and the account email queue with overlapping runs locked out. Provider limits, retries and backfill queues can delay individual observations beyond ten minutes. Dashboard refresh reads stored values and does not guarantee a new provider observation.

Copy `config.example.php` to `config.private.php` in the installation root and fill in only the services you enable. Set **RIVER_BASE_URL** to the HTTPS URL of the public application directory. SMTP host, port, TLS mode, credentials and sender enable queued invitations and password recovery. The worker delivers queued messages. Verify real delivery on your host. Keep this configuration outside the public document root; the supplied Apache rules also deny access to it.

| Role | Access |
| --- | --- |
| Admin | Agency management, operational editing and report approval. An administrator assigned to agency 1 can manage and switch agencies across the installation. |
| Editor | Agency operational views, event and draft editing, readings/imports and report attachments; no finalization or account administration. |
| Reviewer | Agency reports/history/audit and report finalization or withdrawal; no draft editing or event deletion. |
| Viewer | Primary default dashboard only, five-minute saved-data refresh, hidden dashboard/refresh controls; no alerts, audit or history exports. Gauge details are available for gauges on that dashboard. |

Other agencies keep operational SQLite databases and private files in separate subdirectories. Identities and authentication remain in the root database. Agency admins manage only their assigned agency; protect agency 1 administrator access accordingly.

Draft autosave is opt-in, every eight seconds, after the event and required draft fields are valid. Version conflicts stop autosave and preserve text for review. Saved narrative versions can be inspected in revision history; previously unsaved text cannot be recovered. Finalized reports remain fixed snapshots. PDF generation runs on the server, includes retained images, and does not fetch live camera frames.

CoCoRaHS multi-day XML ingestion is opt-in. Significant-weather XML import and a configurable official export URL are included, but a working live significant-weather feed has **not been verified**. Do not assume an export succeeded when the provider returns daily XML for a different requested type. Rainfall totals use one station and bounded non-overlapping measurement intervals. Date-only multi-day start labels do not establish a measured start instant and are excluded from calculated totals. Gaps, overlaps, trace values and incomplete coverage are explicit; rainfall threshold alerts require complete, fresh coverage.

USGS history jobs process bounded six-hour windows, shrinking requests when necessary and retrying errors without advancing the cursor. Large requests may require many worker runs; provider coverage determines what can be recovered. Metadata checks retain old readings and create distinct references on detected changes. This is reference tracking, not a verified conversion between vertical datums or reconstruction of past datum epochs.

See **THIRD-PARTY.md**, **UPGRADE.md**, **ROADMAP.md** and **VALIDATION.md** for bundled libraries, upgrade precautions and acceptance boundaries.


## 0.5.1 dashboard and inbox cleanup

**Monitor** contains the dashboard picker and tiles. Admins use the separate **Dashboard settings** page for creation, renaming, deletion, refresh settings, tile additions and layout editing. The same tile preview moves between pages; unsaved layout edits are preserved until saved or explicitly discarded when switching dashboards.

Click a gauge tile or its linked title to open that sensor's detail page: a larger graph, latest reading, trend/status, thresholds, current reference and 20 recent readings. Graphs use up to 1,000 retained current-reference readings. Flow and height remain separate sensors. Viewers can open details for gauges included in their primary dashboard; history exports and other operational pages remain unavailable.

The alert inbox shows only items needing acknowledgement, ten per page. Previous/Next accesses older pending alerts. Acknowledged records remain stored but disappear from the inbox. An empty inbox says **No alerts need acknowledgement**.

Authenticator enrollment, sign-in challenges and the Security button have been removed. The upgrade clears legacy enrolled/pending secrets and recovery codes, and revokes sessions belonging to previously enrolled accounts once. Password login and email recovery continue. The header no longer displays the account-name/role tag; admin identity remains on the account page.


## 0.5.2 PDF and provider diagnostics

Server-generated PDFs embed gauge SVG charts as image assets so plots and axis labels render in Dompdf. Browser report charts continue using inline SVG. Stored readings, snapshots and final report content are not rewritten.

CoCoRaHS region status now distinguishes last attempt from last successful fetch, reports returned, additions/revisions and newest observation in that export. An empty export keeps saved observations. Fetch failures retain the prior successful diagnostics and display the error. Older source observations remain stale; no missing observation is fabricated as current or as zero rain. The public OH-AZ export inspected during this release returned October 22 observations on October 28, so a successful check can legitimately have no newer data to store. These diagnostics populate on the next successful check after upgrading.

In the published 0.5.2 package, the webhook queue used aggregate counts and a collapsed latest-ten list. Version 0.5.3 removes that integration completely.


## 0.5.3 navigation and tile cleanup

- Dashboard tiles omit raw reference identifiers and repeated rainfall explanation/source-check text. Reference details remain on the gauge detail page; rainfall source/freshness diagnostics remain on CoCoRaHS rainfall. Status, timestamps, provider errors and paused imports stay visible.
- Webhook setup, sender, retry actions and delivery queue UI are removed. Local alert acknowledgement and account SMTP mail remain.
- Account & users is an admin-only header control beside Full screen and Sign out.
- History combines browsing/export with an expandable manual import section for admins/editors. Reviewers cannot import; viewers cannot access History.

These changes are included in river-watch-0.5.3-web.zip. Upload is separate; no hosted deployment has been performed.


0.5.4: Admins can open **Alerts & scheduler → Alert settings** to jump to gauge thresholds or manage rainfall rules using a station picker. Existing alert rules and the local inbox are preserved. Email delivery for operational alerts remains future work.

### Source follow-up held for the current session

Admins can edit a rainfall rule in place or cancel the edit. An unchanged save preserves evaluation state; a changed rule preserves its enabled/paused setting and awaits a new evaluation. Identical rules cannot be added twice. Existing alert records are preserved. These source changes are not in the 0.5.4 ZIP and have not been deployed.

Rainfall rules now explain whether they are paused, waiting for an observation, stale, or missing complete coverage. The last completed evaluation is labeled separately from current coverage. Opening Alert settings does not send or acknowledge alerts.

The admin alert inbox lists pending alerts only. Expand **Acknowledged alerts** to view retained records ten at a time, newest created first. New acknowledgements show the account and acknowledgement time separately from the alert creation time. Older entries show that acknowledgement details were not recorded.

Use the **Alert type** picker under **Acknowledged alerts** to narrow history to gauge status, rainfall thresholds, gauge reference changes, or finalized SITREPs. Changing filters returns to the newest matching alert.


## Held source completion - 2026-11-30

Optional operational email alerts are now implemented in source, disabled by default. Admins configure recipients under Alerts & scheduler > Alert settings > Email alerts. New gauge status changes, rainfall thresholds and reference changes are queued for the ten-minute worker; prior notices are not replayed. Agency queues retain delivery status, retry at most five times, expire pending mail after 24 hours, and cancel pending mail when disabled or recipients are removed. Delivery does not acknowledge inbox records. Actual hosted SMTP acceptance remains pending.

Provider-history job IDs now identify the job rather than its audit entry. Cancellation survives an in-flight response and queued jobs take turns. Unconfigured significant-weather automation is explicitly skipped without false worker errors; extended XML import uses a region picker.

Run bin/preflight.php for read-only prerequisite checks and tests/verify.ps1 for local verification. See OPERATIONS.md, RELEASE-CHECKLIST.md and ROADMAP.md. Automatic schema additions preserve existing operational records. This work is source-only: the existing 0.5.4 ZIP and hosted installation remain unchanged under the release hold.


## 0.5.5 release

The user authorized release, commit, push and hosted update. Version 0.5.5 includes all previously held source refinements, optional operational email, provider-job fixes, prerequisite checks and operations/release documentation. Hosted acceptance is recorded separately in VALIDATION.md; optional significant-weather automation and numeric datum conversion retain the documented limitations.


0.5.5 is now deployed to the existing standalone hosted installation. Production assets and private-path protections passed acceptance. The ten-minute cron entry is installed and a manual worker run completed without errors. SMTP remains unconfigured; email delivery and signed-in hosted workflow checks remain separate acceptance steps. See VALIDATION.md for scope.
