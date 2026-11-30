# River Watch release roadmap

Release 0.5.5. The user has lifted the previous hold and authorized packaging, commit, push and hosted update. Local/server checks pass and 0.5.5 is deployed. Production assets, private-path protections and one successful worker invocation are verified; detailed boundaries are recorded in VALIDATION.md. The old 0.5.4 ZIP is retained as a historical artifact.

## Implemented

- Dashboards, cameras, separate layout settings, selectable gauge sensors, gauge detail graphs, manual readings and CSV import/export.
- USGS discovery, scheduled polling, bounded history jobs, metadata-change detection and separate references without rewriting old values.
- CoCoRaHS daily and multi-day ingestion, retained revisions, explicit coverage/freshness, rainfall totals and threshold rules.
- Events, draft autosave and narrative revisions, review/finalization, frozen snapshots, branding/images, PDF/JSON/CSV output, audit, reversible deletion/restoration.
- Admin/editor/reviewer/viewer roles and agency isolation. Viewers see only the primary dashboard and its gauge details, refreshing saved data every five minutes.
- Invitations/recovery through queued SMTP account mail; ten-minute all-agency worker.
- Local alert inbox and paged/filterable acknowledged history with actor/time tracking for new acknowledgements.
- Source-only: rainfall rule editing and diagnostics; optional operational email alerts with isolated recipients, retries, expiry and delivery history; provider-job cancellation/fair scheduling fixes; read-only deployment preflight and repeatable local verification.

## Release gates

1. Finish local regression and upgrade checks. Record exact results in VALIDATION.md.
2. Build and validate a fresh web ZIP containing all matching source files and libraries. Exclude private configuration, storage, development runtimes and fixtures.
3. Preserve a consistent private-data/configuration backup, upload, and accept the hosted workflow and all four roles. Recheck PDF charts, agency logos and attachments on the host.
4. Install/observe DreamHost cron every ten minutes with browsers closed. Confirm web and CLI use the same configuration and storage.
5. Configure SMTP and explicitly enable agency alert recipients only when wanted. Verify actual invitations/recovery and operational delivery; local injected transports are not live SMTP acceptance.

See RELEASE-CHECKLIST.md and OPERATIONS.md for the concrete handoff.

## Provider boundaries and deferred research

A working automatic official significant-weather feed remains unverified. Manual validated XML import is supported. Without a configured URL, significant-weather polling is skipped without treating the optional integration as failed; multi-day checks continue. Wrong-format daily responses are rejected. Do not label this feed live until provider access and response format are confirmed.

Numeric vertical-datum conversions and historical epoch reconstruction are not implemented. Current metadata transitions and historical-unverified references preserve raw data. Long provider-history coverage and real datum transitions require provider acceptance; local fixtures cannot establish completeness.

Missing rainfall intervals remain incomplete and cannot trigger or clear rainfall rules. Old unsaved narratives and legacy acknowledgement identities cannot be reconstructed.

Authenticator/MFA and webhooks were deliberately removed. They are not outstanding release tasks.
