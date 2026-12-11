# Known limitations

Last updated 2026-12-12. These are not defects to hide; they are unverified or unimplemented areas.

## Environment blockers

- No PHP/Composer, MySQL or Redis on this machine, no backend `.env`, and no development user credentials. The Laravel API was never started. All authentication/API tests use mock `HttpMessageHandler`s only.
- Shell is not elevated: service control (`Stop-Service`), MSI install/upgrade/uninstall and permission tests cannot run.
- No second standard user account, so unauthorized named-pipe access and filesystem negative tests are not run.
- No TallyPrime / Tally ERP 9 installation or customer data; application-level restore verification is not run.

## Unimplemented / partial functionality

- **Download and restore execution:** the desktop can request a restore, but there is no worker restore job, signed-download-token use, chunk reassembly or file reconstruction. Two-way synchronisation is therefore **not** claimed.
- **VSS / source capture:** no `ISourceCapture` implementation; capture methods are only sent as strings to the API.
- **Per-file manifest production:** the current Laravel API builds `manifest_json` server-side from whole-file uploads; there is no client-side manifest upload route. Compressed chunk bytes from `Chunker` are not used because the server chunks uploaded files itself.
- **Rename/deletion intent:** watcher events mark a folder dirty and trigger a full rescan; no explicit old→new path mapping or deletion-record API calls.
- **Per-chunk resume:** resume state is per file/hash join, not per chunk offset.
- **WPF token use after restart:** the WPF API client still needs a bearer token for read-only views; session persistence beyond the worker's token is limited.
- **Server-side folder config endpoints** (`/folders`, sync-runs, conflicts, deletions) are not wired to the desktop client; folder configs are local SQLite only.
- **SCM service IPC:** the installed service binary predates the IPC framing fix and was not updated (elevation required). IPC is verified against a published worker process, not the SCM-hosted service.
- **Installer lifecycle:** MSI builds, but installation/upgrade/uninstall were not verified; silent install failed with Error 1925 (insufficient privileges).

## Security notes

- Pipe ACL is limited to the service identity, SYSTEM, Administrators and explicitly configured SIDs. Broad SIDs are rejected.
- DPAPI `LocalMachine` remains machine-scoped; database file ACLs are the compensating control and still need P2-15 verification.
- No secrets are logged or committed. The test API URL is localhost; no production account or data was used.

## Production readiness

**NOT VALIDATED.** Build and unit-test success, and a local IPC smoke test, do not prove Windows runtime, cloud synchronisation, restore, installer or security behaviour. Complete the blocked items above before any production use.
