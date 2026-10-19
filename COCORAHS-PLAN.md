# CoCoRaHS integration plan

Researched October 14, 2026. This is a proposed extension, not a shipped feature.

Keep River Watch independent of OPSHUB. Represent precipitation observations separately from river readings; do not apply river rising/falling rates or feet-and-inches water-level formatting to accumulated precipitation.

## Proposed first version

- Saved stations with CoCoRaHS ID, name, location, source attribution and optional station page link.
- Separate precipitation observations: report identity, observation/report times, timezone, accumulation period, amount/unit, trace flag, missing flag, daily versus multi-day report type, source and revision identity.
- Explicitly mapped CSV import with preview, validation, duplicate handling and retained source provenance; manual observations clearly labeled as manual rather than verified provider downloads.
- Dashboard rainfall tiles and date-range history/export. Never treat trace as an exact numeric zero or missing reports as zero rainfall. Do not double-count overlapping daily and multi-day accumulations or describe partial coverage as a complete period total.
- Flood SITREP rainfall section with frozen station observations and their reporting periods, quality/coverage and attribution.
- Optional approved-feed adapter later, integrated with existing worker health, bounded requests and cached observations. Poll frequency follows provider requirements.

## Data access decision

Official public export interface: https://data.cocorahs.org/cocorahs/Export/ExportManager.aspx
Official API status: https://webapi.cocorahs.org/ says it is not currently intended for external data users and directs users to request access from info@cocorahs.org.
Data attribution policy: https://www.cocorahs.org/content.aspx?page=datausagepolicy

Choose CSV/manual first, or supply the documentation for an approved automated feed. No scraping adapter or undocumented API contract is assumed. No request for access has been sent.
