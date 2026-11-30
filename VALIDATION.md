# River Watch 0.2.0 validation

Date: October 13, 2026. Local verification used PHP 8.5.9 with PDO SQLite and cURL on Windows and isolated synthetic data.

## Passed

- 79 PHP checks: 45 existing gauge, provider-fixture and camera checks, plus 34 operations checks covering additive migration, dashboard deletion, reversible gauge archive, preserved references, bounded history sampling and retained peaks, pagination, CSV safety, draft versions, immutable final reports, private attachments, alert deduplication and worker delivery gates/retries.
- 30 HTTP integration checks: 12 baseline checks and 18 new checks covering history/export, dashboard deletion, archived reading rejection, events, drafts, private images, final snapshots, authenticated report/JSON output and disabled outbound delivery.
- PHP and JavaScript syntax checks passed. Archive inspection and rerunning both PHP suites against extracted source are release checks.
- Browser inspection of local synthetic events, draft saving, image upload, final report rendering, history graph and mobile layout. The mobile events page had no horizontal overflow. Final report controls were disabled. The native finalization confirmation stalled automation; finalization passed HTTP tests and a synthetic final report was rendered after CLI finalization.
- A local CLI worker run recorded health with no errors and delivery disabled. This verifies local execution, not a hosted recurring schedule.
- Live USGS station metadata search by name/state returned two St. Marys-area stations. This verifies discovery, not live observation ingestion or prolonged polling.
- A read-only request to the existing hosted installation confirmed the install-root redirect into public/. That installation did not yet contain the new operations script.

## Acceptance boundaries

This release has not been deployed remotely. Hosted extensions, writable private storage, upgrade migration, cron scheduling, live USGS observations, real camera compatibility and long-running/concurrent operation still require acceptance on that host. Chrome automation timed out; local browser inspection used the in-app browser.

Outbound webhooks were tested with synthetic callbacks only; no external notification was sent. Delivery requires both the installation preference and explicit environment enablement. SMTP, SMS and provider-specific integrations are not included.

Camera images attached to reports are manually uploaded and retained privately. Live camera links are not frozen video evidence. Printing to PDF uses the browser; no server PDF engine is included. Gauge snapshots use readings available as of the report period end. Automatic datum reconciliation and long-term provider backfill are not included.

Test databases, credentials, runtime, local launchers and preview fixtures are excluded from the web ZIP. OPSHUB was not modified.

## 0.2.1 follow-up — October 13, 2026

Added permanent gauge deletion with typed ID confirmation, dashboard-tile cleanup, alert-state cleanup and SITREP-reference protection; duplicate station/series prevention; measurement/unit/ID selector labels; clearer sensor selection and same-station discovery shortcut. No further schema change. All 45 baseline and 44 operations PHP checks pass on extracted release source, and PHP/JavaScript syntax checks pass. Ten new checks cover deletion rejection, retained data on cancellation, references, child cleanup, sensor uniqueness and distinct sensor acceptance. The 30 HTTP checks above are evidence for 0.2.0, not rerun for this follow-up. New deletion controls/native prompts have not been browser-tested or deployed.

Hosted Chrome read-only inspection confirmed schema 2, saved dashboards/gauges, 77 retained USGS readings in the selected range, visible embedded camera imagery and the event screen. Worker health recorded no scheduled runs. No operational records were deleted or edited. Existing station gauges include both gage-height and discharge series; each requires its own unit-appropriate thresholds.


## 0.3.0 CoCoRaHS release — October 14, 2026

- 114 PHP checks pass: 45 baseline, 44 operations and 25 new rainfall checks. Rainfall fixtures cover date-coded URLs/GMT timestamps, region validation, unsafe XML/entity rejection, wrong-region/invalid-value rejection, trace/missing/zero distinction, valid empty feeds, throttling, idempotence, revisions, retained data on failure, station selection/history, frozen final SITREP rainfall and paused automatic polling.
- All 30 existing HTTP checks were rerun successfully, plus six rainfall HTTP checks for state/capability, live stored history, full CSV, throttling, invalid CSRF and signed-out export rejection.
- Local browser test added OH-AZ, fetched the real public XML through application cURL, saved 16 daily observations from two stations, selected Wapakoneta for reports and displayed its eight daily history rows. Missing and zero snow fields display distinctly. The returned latest observations were dated October 12, explicitly marked older than 48 hours. No captured browser warnings/errors.
- The first exploratory export used an incorrect county abbreviation and returned a provider 500; the proper OH-AZ code returned 200 XML. Tests and UI require CoCoRaHS station-region codes. This verifies live source retrieval/local ingestion, not hosted ingestion or a long-running provider contract.
- New rainfall tables are additive and preserve existing data. PHP and all frontend JavaScript syntax are checked. The web-only ZIP is inspected and all three PHP suites are rerun from extracted source.
- This release has not been uploaded to the remote host. Hosted SimpleXML/cURL/storage, scheduler, repeated updates and report printing still need acceptance. Native gauge deletion prompts remain locally untested. OPSHUB files were read only and were not modified.


## 0.3.1 rainfall dashboard tiles — October 14, 2026

120 PHP checks passed (45 baseline, 44 operations, 31 rainfall), including six new checks for tile modes/sizing, unknown stations/modes, layout persistence, history/latest state and paused-region state. All 36 local HTTP checks were rerun successfully. PHP and frontend JavaScript syntax checks passed. Browser tests added both rainfall tile modes to a mixed camera/river dashboard, saved/reloaded, verified eight retained daily bars and latest 0.02-inch report, moved the rainfall graph earlier, changed its height and saved. No captured browser warnings/errors. Test changes used isolated local data only; native hosted operation/mobile layout remains to be accepted. The web ZIP excludes runtime/data/credentials and all three PHP suites are rerun after extraction. Existing 0.3.0 live provider retrieval evidence remains applicable; no new hosted deployment occurred.


## 0.3.2 event/SITREP save follow-up — October 15, 2026

Read-only hosted Chrome inspection recovered two existing test events and a saved draft under TEST, including its preparer, gauge selection and camera observation. No hosted records were changed. The existing page reset selection to New event after reload; selecting the saved event recovered its report list. This evidence does not prove every reported save attempt succeeded.

The update restores saved selections, adds inline pending/success/error messages and coalesces routine refreshes while allowing an explicit save to request fresh event data. Local browser verification created and edited a synthetic event and SITREP narrative, reloaded twice and verified the selected event, draft, updated description and updated summary reopened intact. An intentionally invalid next-update date produced an inline Not saved explanation; clearing it and saving succeeded. No captured browser warnings/errors. No autosave or unsaved-text recovery is claimed.

All 120 PHP checks and 30 authentication/core/operations HTTP checks passed again. The six rainfall HTTP checks were not rerun for this frontend-only fix. PHP/JavaScript syntax and extracted-package PHP suites are release checks. New hosted behavior requires upload and acceptance; the existing hosted draft was left open in Chrome. Runtime, credentials and test databases are excluded from the web-only ZIP.


## 0.3.3 report personalization — October 16, 2026

136 PHP checks pass: 45 baseline, 44 operations, 31 rainfall and 16 branding checks. New checks cover empty defaults, agency/logo persistence, content-addressed private files, retained logos on text edits, title defaults, SVG/invalid/oversized rejection, unchanged settings after validation errors, draft branding, frozen final text/logo and retained image files after removal, and audit records. All four suites are rerun from extracted package source.

38 local HTTP checks pass (12 baseline, 18 operations and eight branding). Branding checks cover save, rendered agency/title, escaped footer, authenticated logo MIME, frozen identity after settings changes, old-logo retention, invalid CSRF and signed-out logo denial. Rainfall-specific HTTP checks were not rerun for this change. PHP and frontend JavaScript syntax pass.

Local browser verification saved agency/title/contact/footer, uploaded a test screenshot image as the logo, saved a new synthetic draft and inspected the report header. The image loaded, used the 110-by-110 containment box and retained its proportions. A screenshot is supplied with synthetic labels; its image is a test fixture rather than an agency identity. Actual logo printing, mobile layout and hosted deployment remain acceptance tasks. No hosted records/settings or OPSHUB files were modified. Private logos, database, credentials and runtime are excluded from the web ZIP.


## 0.3.4 event audit — October 17, 2026

155 PHP checks pass (45 baseline, 44 operations, 31 rainfall, 16 branding, 19 event audit). New checks cover event create/update context, changed fields, draft versions, image and finalization context, legacy event/report resolution, event/action/time filters, exclusions, paging/clamping, invalid filters and no success entry after a rejected save. Event ID filtering explicitly casts the bound parameter to integer to handle SQLite expression affinity.

45 local HTTP checks pass: 12 baseline, 18 operations, eight branding and seven event audit. New HTTP checks exercise authenticated bounded results, event/action/date filters, invalid action rejection, CSRF and signed-out denial. Rainfall-specific HTTP checks were not rerun. All PHP and JavaScript syntax is checked, and all five PHP suites are rerun after ZIP extraction.

Local browser inspection displayed retained legacy records, filtered a newly created synthetic event/action, expanded its recorded fields and tested a date filter with no results. No captured browser warnings/errors. Server paging is covered by PHP tests; UI paging with a large dataset and mobile layout remain acceptance tasks. No hosted data was changed or new release deployed. Private runtime/test databases/credentials are excluded from the web ZIP; existing operational data must be preserved during upload.


## 0.4.0 multi-user release — October 18, 2026

188 PHP checks pass: 45 baseline, 44 operations, 31 rainfall, 16 branding, 19 event audit and 33 user checks. User checks include fresh setup, legacy hash migration/removal and repeatability, retained dashboard, rejected legacy sessions, last-admin guards, case-insensitive uniqueness, role validation, secret-free public profiles, viewer allowlist/default-deny, disable/reset/role-change revocation, actor retention after self-demotion, password length and space preservation.

92 local HTTP checks pass: the existing 45 core/operations/branding/audit checks (updated to consume the new CSRF after login) and 47 multi-user checks. New checks exercise viewer reads, every one of the 30 current administrative actions returning 403 to a viewer, last-admin protection, current-password requirement, own-password session retention and other-session invalidation, disable/role-change revocation, failed-login throttle, authenticated event actor metadata and CSRF. Rainfall-specific HTTP checks were not rerun. No external notification was sent.

Local browser inspection signed in using the migrated admin, opened user management, then signed out and signed in as a synthetic viewer. Admin controls appeared for admin; viewer navigation omitted management/import and dashboard/event save controls were hidden. The viewer could inspect events with disabled fields. No captured browser warnings/errors. Account creation, password changes and revocation were tested via HTTP, not browser credential editing. Mobile, multi-device and hosted acceptance remain required after upload.

All PHP/frontend JavaScript syntax is checked. All six PHP suites run again after extraction of the web-only ZIP; the package excludes runtime, private databases/files and installation credentials. The running local legacy QA database was migrated and retained existing gauges, reports and dashboards. No hosted installation or OPSHUB source was modified. Authentication rollback requires matched pre-upgrade source/data; source-only rollback is unsafe.


## 0.4.1 dashboard-only viewers — October 18, 2026

211 PHP checks pass: the existing 155 feature checks plus 56 updated user checks. The user suite now denies all former viewer read/export/account-change actions and verifies scoped primary dashboard/gauges/rainfall, omitted history for compact/latest tiles, minimized graph data, unchanged admin snapshots and one-time viewer-policy session revocation. Five Node tests execute the actual scheduling function to verify a fixed 300000-ms viewer interval regardless of the hidden selector value and an unchanged admin scheduler. A live five-minute timing observation was not performed.

98 local HTTP checks pass: 45 core/operations/branding/audit regressions and 53 restricted-viewer checks. Tests verify only one primary dashboard, ignored alternate dashboard parameters, excluded unrelated gauges, fixed refresh metadata, 41 denied administrative/read/export actions, direct GET CSV denial, direct report HTML/JSON/image/logo denial, removed footer and viewer logout. The previous broad-viewer HTTP suite is historical and intentionally not applicable to the tightened policy.

Local browser inspection signed in as a synthetic restricted viewer. Only the primary dashboard and header/fullscreen/sign-out appeared. DOM checks confirmed hidden navigation and toolbar, the selector fixed to 300 and no footer element. No captured browser warnings/errors. Existing primary graph and camera tiles rendered. Hosted/mobile and long-running browser acceptance remain after upload. No hosted data was modified. All PHP/JavaScript syntax and extracted-package PHP/refresh tests are release checks. Runtime, test databases and installation credentials remain excluded from the web-only ZIP.

## 0.4.2 workflow release — October 19, 2026

- Local synthetic regression: 234 PHP checks (45 core, 44 operations, 31 rainfall, 16 branding, 19 audit, 56 accounts and 23 workflow). Workflow cases cover 206 events including older closed events, stale versions, recoverable event/draft deletion and restoration, stable numbering, forbidden edits/finalization under deleted records, immutable withdrawal, pending delivery cancellation, audit and viewer denial.
- Local HTTP regression: 108 checks (12 baseline, 18 operations, 8 branding, 7 audit, 53 viewer restrictions, 10 workflow). Report withdrawal is visible in HTML print output and JSON exports. No hosted records were changed and no external notices were sent.
- In-app browser: saved draft finalized through the new inline confirmation, success displayed and editing locked; event deletion, recovery list and restoration verified. Chrome local preview was attempted but its automation transport timed out, so Chrome acceptance is incomplete.
- Five existing viewer refresh policy checks, PHP/JavaScript syntax, archive privacy inspection and extracted-package PHP suites are release gates.
- The 200-event cap is a confirmed source defect, not proof that it caused this installation's missing events. Hosted data persistence and the user's exact approval failure still require verification after upload. Older unsaved records cannot be reconstructed by this change.

## 0.4.3 dashboard layout — October 19, 2026

PHP syntax and the five existing viewer refresh policy checks passed. Local browser inspection covered the grouped desktop toolbar, phone (390 px) and tablet (768 px) wrapping with no horizontal page overflow. Dashboard selection, edit toggle and refresh remain the same controls with unchanged IDs and handlers. This release changes presentation only; the complete backend regression suites were not repeated. The hosted installation has not been updated.
## 0.4.4 event toolbar — October 19, 2026

Local browser inspection verified aligned event search/selection, consistent 42 px controls, event selection and recovery-filter interaction, and responsive phone (390 px) and tablet (768 px) layouts without horizontal page overflow. The collapsed personalization panel is compact. PHP syntax and five existing viewer refresh policy checks passed. This changes presentation only; backend regression suites were not repeated. The archive excludes Git metadata, runtime, credentials and operational data. No hosted deployment has been performed.


## 0.5.0 local acceptance — 2026-10-26

296 PHP checks (234 existing, 62 advanced), 144 HTTP checks and five viewer-refresh Node checks passed during development. Advanced cases include agency boundaries, role enforcement, MFA replay prevention, one-time account tokens, mocked mail transport, report revisions/conflicts, rainfall coverage and alert deduplication, provider references/backfill failure handling and generated PDFs. Browser draft autosave/reload and narrative revision display passed. A two-page server-generated synthetic report PDF was rendered and visually inspected.

A live CoCoRaHS multi-day sample was inspected; requested significant-weather exports returned daily reports and were rejected as the wrong format. Actual significant-weather ingestion remains unverified. No real SMTP mail was sent, no DreamHost cron task was installed and no hosted deployment was accepted. Actual agency branding/photos, long provider backfills and real datum transitions need hosted/provider acceptance. Synthetic tests do not establish those outcomes.


## 0.5.1 local acceptance — 2026-10-26

Authenticator retirement tests replace enrollment tests: stored secrets are cleared, enrolled sessions are revoked once, password login works and enrollment is no longer dispatched. Inbox tests verify ten pending records per page, older-page access, offset clamping and empty state after acknowledgement. Browser checks verify clean header/login, separate dashboard settings with tile editor, sensor detail graph/readings, and pending-alert pagination. Web deployment still requires upload and hosted acceptance; no production records were modified.

Final 0.5.1 checks: 296 PHP checks, five refresh-policy checks and 144 local HTTP checks passed. Viewer detail access and return to the primary dashboard were also verified in the browser; settings, alert/audit/history-export controls remain hidden.


## 0.5.2 local acceptance — 2026-10-28

304 PHP checks, 12 Node checks (five refresh-policy and seven service-display checks), and 144 HTTP checks passed. Added cases cover embedded chart conversion/namespace preservation, bounded delivery rows with full aggregate counts, preservation of queued messages, successful old exports, failed-fetch diagnostics and empty-export retention. A further authenticated local endpoint generated a three-page synthetic SITREP with five readings; all pages were rendered and visually inspected. Its plotted line and date/value labels render correctly. Chrome verified collapsed delivery counts and successful-fetch/old-source diagnostics using public XML retained locally. Syntax and whitespace checks passed.

The public OH-AZ Daily XML export fetched for October 19–28 returned eight reports, with October 22 as the latest observation for both stations. This verifies that this response contains no newer observations, not that no newer reports exist elsewhere. No production records were modified, no external email/webhook was sent and 0.5.2 has not been deployed or accepted on DreamHost.


## Unreleased held-source acceptance — 2026-11-05

303 PHP checks, eight JavaScript checks, 144 existing HTTP checks and six additional held-change HTTP checks passed. Retired webhook actions return 404 for admins, no new webhook queue entries are created, existing queue rows stay inert through worker runs, and local notifications/withdrawal continue. Account SMTP tests remain in the advanced suite; no external email was sent.

Chrome verified clean tile metadata, admin-only header account control, combined History/import, editor import access, reviewer History without imports, and viewer-only dashboard navigation. Frontend assets now use a development cache key; no release ZIP has been built. Source changes are not deployed. Existing data and the 0.5.2 package are retained.


### Responsive follow-up — 2026-11-05

Chrome viewport checks at 390 × 844 and 768 × 1024 verified that History, expanded CSV import, header controls and dashboard content do not create horizontal page overflow. These are browser viewport checks, not physical handset acceptance. Gauge detail still displays its reference while dashboard tiles omit it. No further runtime defect was found in this review. Documentation was reconciled with webhook removal and the four account roles. Build hold remains active; no new ZIP or deployment.


## 0.5.3 web package — 2026-11-05

The user authorized the ZIP after the source-only hold. Frontend asset keys are 0.5.3. The package is validated by extracting it and running the complete PHP and JavaScript suites, checking archive integrity and excluding private storage, runtime, Git, local fixtures and config.private.php. This release includes the previously verified 303 PHP checks, eight JavaScript checks, 150 local HTTP checks and four-role/responsive Chrome acceptance described above. ZIP creation does not deploy to DreamHost or establish hosted acceptance of 0.5.3.


## 0.5.4 alert settings

Local checks cover the alert settings station list, existing rule retrieval, agency isolation and denial of rule access to non-admins. Hosted deployment and live alert delivery were not exercised.

### Held rainfall-rule editing follow-up

316 local PHP checks and eight JavaScript checks passed. The added checks cover in-place edits, paused-state preservation, unchanged saves, duplicate rejection, and invalid IDs and time windows. The existing suite also checks coverage-based alert suppression and notification deduplication. No new package was built and the hosted installation was not touched.

Held-source coverage diagnostics: 322 PHP checks and 13 JavaScript checks passed. The new checks cover paused, missing, stale, incomplete and ready rules, and verify that viewing settings does not create alerts. The existing 0.5.4 ZIP was verified unchanged; no hosted checks or deployment were performed.

Held alert history: 328 PHP checks and 19 JavaScript checks passed, including pagination, separation from pending alerts, administrator authorization, agency isolation and escaped rendering. Existing 0.5.4 ZIP hash remains unchanged. No new ZIP or hosted deployment.

Held acknowledgement details: 333 PHP checks and 21 JavaScript checks passed. Checks cover actor and timestamp recording, repeat acknowledgement preserving the first record, missing and invalid IDs, and rendering older records with no recorded acknowledgement details. The schema adds a separate table and an index; older alert rows are kept intact. No ZIP or hosted change.

Held alert-history filter: 336 PHP checks and 21 JavaScript checks passed. Pagination tests cover matching acknowledged records, an empty result and invalid filter input. The 0.5.4 ZIP hash is unchanged; no package or hosted update was made.

Held alert upgrade smoke test: nine local HTTP checks passed against current source using a fresh synthetic database initialized by the extracted 0.5.4 ZIP. A legacy acknowledgement and rule survived; the new acknowledgement records its actor and time, moves out of the pending inbox and appears in filtered history. CSRF and viewer access restrictions were verified. Paging and retry behavior passed in the 25-check JavaScript suite. No real records were used and no notices were sent externally.


## Held source release-readiness pass - 2026-11-30

366 PHP checks and 25 JavaScript checks pass (103 advanced, 24 alert email, 16 branding, 45 core, 19 audit, 46 operations, 34 rainfall, 56 users and 23 workflow). Required-extension/library/storage preflight and PHP/JavaScript syntax checks pass. The new repeatable entry point is tests/verify.ps1. All suite data is synthetic and isolated.

203 HTTP assertions pass across core, operations, branding, rainfall, audit, accounts, event/SITREP lifecycle, restricted viewers, agencies and retired webhook routes. The legacy rainfall HTTP test now has an explicit synthetic October fixture; legacy viewer expectations were corrected to the intentionally restricted policy. A further 13 HTTP upgrade checks pass using a database initialized by extracted 0.5.4: rules and old acknowledgements survive, acknowledgement metadata records correctly, CSRF/role checks hold, and operational email starts disabled without historical queue replay. Scratch HTTP harness/evidence remains outside the web source under work/.

Chrome on an isolated local server verified in-place rainfall edits, disabled email recipient settings, acknowledgement removal from the inbox, actor/time history, type filtering, and viewer-only navigation. A 390x844 viewport showed no horizontal alert-page overflow. No captured console errors or warnings. The preview tab and local servers were closed; no hosted tab or data was changed.

An authenticated endpoint generated a three-page PDF with a five-reading chart. Every page was rendered through Poppler and visually inspected: text, plotted line, axes, dates and page breaks are readable without clipping. This is local synthetic acceptance, not hosted PDF acceptance.

Operational email tests inject a transport and never send externally. They cover disabled defaults, SMTP/recipient validation, recipient normalization, notification/recipient deduplication, successful delivery/attempt counts, locking, private failure diagnostics, backoff/five-attempt limit, expiry, cancellation and agency/viewer isolation. New gauge/rain/reference notices can be emailed only after an administrator explicitly enables recipients. Existing webhook rows remain inert.

Provider fixes cover skipping an unconfigured significant-weather feed without a false worker failure, correct queued-job IDs, cancellation during provider transport, fairness across bounded jobs and rejected missing/invalid control IDs. A working official automatic significant-weather response is still unverified; manual validated import remains available. Numeric datum conversion and historical epochs are not implemented.

The existing river-watch-0.5.4-web.zip remains unchanged: SHA-256 e897680f5f9d593f14fbb9dbbafd7336187a005614e89d4c761ef992fca4a275. No replacement ZIP, deployment, commit, push or external notification was performed. RELEASE-CHECKLIST.md separates local checks from packaging/hosted acceptance. The release hold remains active.


## 0.5.5 release authorization

The user explicitly lifted the update hold by requesting completion, commit, push and live-site update. Full local verification passed again: 366 PHP and 25 JavaScript checks. Release assets use 0.5.5. Hosted deployment and acceptance results will be recorded after application; source tests alone do not establish them.


## 0.5.5 hosted deployment acceptance

Version 0.5.5 was deployed to the existing standalone auglaize.co/river installation after explicit release authorization. The server staged and verified the archive hash, passed PHP 8.4.28 prerequisites and all 366 synthetic PHP checks, and checked first-party PHP syntax before application. The deployment briefly enabled maintenance, held worker locks, and backed up code/private storage with SQLite online backups. All 393 package files matched their staged copies; existing operational row counts across the database were unchanged by additive schema initialization. Configuration, readings, events/reports, images and identity data were retained. Private rollback material and a deployment receipt are stored outside the web root.

Chrome loaded the production sign-in page and confirmed stylesheet/all eight script cache keys are 0.5.5 without captured console errors. The browser was not signed in, so post-deployment authenticated UI acceptance was not performed. Nine public HTTP checks passed: root/public pages load, state requires authentication (401), and app/bin/data/tests/lib/private-configuration paths are denied (403).

A ten-minute River Watch CLI cron entry was installed in the correct hosting account, preserving every existing cron line. A manual invocation of that same worker completed with exit 0, zero provider/service errors and one agency processed. No account email was sent. This is a successful worker invocation plus installed schedule; it is not yet observation of multiple unattended scheduled intervals.

SMTP and automatic significant-weather URL are unconfigured on the host. Operational email remains disabled pending intended recipients and server configuration. Actual email delivery, multiple scheduled intervals, signed-in workflow acceptance, real historical provider completeness and datum-transition acceptance remain separately unverified. Numeric datum conversion/historical epoch reconstruction remain outside implemented scope. Webhooks and authenticator enrollment remain retired.


Additional hosted-runtime acceptance: 25 HTTP checks passed against the deployed PHP source through a temporary loopback PHP server using isolated synthetic storage. This covered setup/accounts, manual readings, branding, editor saves/autosave/revisions, rejection of stale saves, reviewer finalization, server PDF generation, viewer restrictions, CSRF, default-disabled email and two-agency isolation. Production records were not used or changed. The generated final three-page PDF was downloaded privately, rendered through Poppler and all pages visually inspected; chart, labels and narrative rendered correctly. This is hosted-runtime synthetic acceptance, not a signed-in production browser workflow.
