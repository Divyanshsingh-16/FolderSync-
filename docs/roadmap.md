# Development Roadmap

Work proceeds phase by phase. A phase is complete only when its exit criteria are met, tested, and documented.

Milestones:

- **M1 Platform** — phases 1–4: API, tenancy, storage engine, backup protocol.
- **M2 Client & Recovery** — phases 5–7: Windows client, backup engine, restore.
- **M3 Commercial SaaS** — phases 8–9: billing, web product surfaces, admin.
- **M4 Durability & Launch** — phases 10–12: S3 replication, hardening, beta, launch.

| Phase | Scope | Exit criteria |
|-------|-------|---------------|
| 0. Architecture & foundations | Architecture documents, ADRs, threat model, API conventions, repository standards, CI skeleton | Decisions approved; docs committed |
| 1. Backend identity, tenancy, API foundation | Laravel project, MySQL/Redis, error handling, health endpoint; users, tenants, memberships, invitations, roles; Sanctum auth; tenant middleware; audit foundation | Auth and tenant-isolation tests green; two tenants provably cannot see each other |
| 2. Web foundation & auth | React app, design tokens, routing, auth screens, onboarding, tenant switcher, generated API types | Playwright signup → login → onboarding passes |
| 3. Devices & backup configuration | Device registration/revocation/heartbeat; backup sets; schedules; entitlement stubs; web pages | Device lifecycle and backup-set CRUD work with tenant isolation |
| 4. Storage engine & backup protocol | Chunk store, verification, dedupe, refcounts, manifests, snapshots, resumable uploads, commit, usage, GC dry-run | Simulated client completes a backup; duplicate data stored once; GC never deletes referenced chunks; crash/corruption tests pass |
| 5. Windows client foundation | Solution, core projects, API client, SQLite store, service host, IPC, DPAPI, login/device registration, WPF shell, logging | Install, login, register device, view backup sets; service runs without UI |
| 6. Backup engine & Tally source | Scanner, VSS, FastCDC, zstd, upload/resume, scheduler, watcher, Tally strategies, bandwidth controls | Backup completes while Tally is running via VSS; interrupted run resumes; manifest verified |
| 7. Restore & recovery | Server restore jobs, signed downloads, client restore engine, staging, conflict handling, rollback, Tally-safe restore, restore history | Full and selective restore hash-verified; failed restore leaves original data intact |
| 8. Plans, quotas & billing | Plans/entitlements, subscription lifecycle, payment provider, webhooks, invoices with GST, dunning, quota enforcement | Webhook idempotency; upgrade/downgrade flows; quota blocks new backups but never deletes data |
| 9. Web product surfaces & admin | Dashboard, snapshots/file browser, restores, usage, team, audit log, notifications, settings, staff console | All core workflows operable without developer intervention; accessibility checks pass |
| 10. S3 replication, retention & durability | S3 mirroring and verification, read fallback, retention/purge, deep GC, metadata backups, DR runbook | Primary disk loss recovered from S3 in a drill; purge safety tests pass |
| 11. Security hardening & beta | Security review, rate limits, MFA, token rotation, penetration-test fixes, load/failure testing, monitoring, legal documents, pilot customers | Beta SLA targets met; no critical security findings; successful restore drill with real Tally data |
| 12. Installer, update & launch | Signed installer, auto-update, release pipeline, production deployment, pricing/support processes | First paying customer completes backup and restore end-to-end |

## Post-v1 roadmap

- Bidirectional folder sync with conflict detection and loop prevention.
- Browser-based desktop login (OAuth-style loopback flow).
- Mobile monitoring application.
- Web ZIP export for small snapshots.
- Additional storage regions.

## Cross-phase rules

- Every phase ships migrations, tests, and documentation.
- No phase starts before the previous phase meets its exit criteria.
- Architectural or destructive changes require authorization.
- Customer backup data is never deleted because a subscription expired.
