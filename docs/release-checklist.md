# Release checklist

Every item must be executed and signed off on the target environment. Do not
claim production readiness from passing local tests alone.

## Build and automated checks

- [ ] `composer install --no-dev --prefer-dist --optimize-autoloader` succeeds.
- [ ] `php -m | grep -i zstd` reports the extension.
- [ ] `php artisan test --compact` — record tests/assertions/result.
- [ ] `composer audit` — review and mitigate findings.
- [ ] `npm run build`, `npm test`, `npm run lint` — record output.
- [ ] `dotnet build -c Release` and `dotnet test --no-build` — record output.
- [ ] `php artisan route:cache` and `config:cache` succeed; caches cleared on rollback.

## Deployment

- [ ] `.env` reviewed: `APP_DEBUG=false`, HTTPS URLs, secrets, Redis, MySQL, private storage path.
- [ ] `php artisan migrate --force` applied; rollback plan documented.
- [ ] Nginx serves only portal assets; `/api` proxied; private storage not reachable over HTTP.
- [ ] TLS certificate, renewal and HSTS verified.
- [ ] PHP-FPM and Horizon supervised; `schedule:run` active; `schedule:list` matches the runbook.
- [ ] Storage permissions: web user cannot write outside designated directories.
- [ ] S3 credentials scoped to the replication prefix; `FS_REPLICATE=true`.

## Security verification

- [ ] Authentication tests pass (invalid credentials, expired token, logout).
- [ ] Authorization tests pass (customer roles, staff roles, admin RBAC).
- [ ] Tenant isolation tests pass across API endpoints and admin portal.
- [ ] File access test: guessing another tenant's UUID returns 404 and no content.
- [ ] Webhook signatures verified; replayed webhook is a no-op.
- [ ] DPAPI token storage verified on Windows; no plaintext credentials on disk.
- [ ] Named pipe ACL verified: non-staff local user cannot connect.

## Recovery and performance drills

- [ ] Restore drill: whole-file SHA-256 matches the manifest.
- [ ] Corrupt chunk drill: restore fails, original data untouched, error code recorded.
- [ ] Primary disk loss drill: verified S3 replica used successfully.
- [ ] S3 outage drill: backups continue, replicas retry after recovery.
- [ ] Large file upload and interrupted resume drill completed.
- [ ] Concurrent device drill completed within quota and rate limits.
- [ ] Large backup history pagination drill completed.
- [ ] Storage capacity limit drill: quota blocks new backups but never deletes data.
- [ ] Database backup restore drill completed; RPO/RTO measured.
- [ ] Subscription expiry drill: backups blocked, restores and data preserved.

## Windows release

- [ ] Self-contained WPF and Worker publish succeeds for `win-x64` (and `win-arm64` if supported).
- [ ] Installer signs binaries; Windows Service registered with automatic startup.
- [ ] Service continues after WPF closes; queued jobs complete.
- [ ] Network interruption: retries and resumes without duplicate uploads.
- [ ] Reboot: pending jobs recovered from local SQLite.
- [ ] Clean uninstall removes service and binaries without deleting customer data unintentionally.

## Sign-off

| Role | Name | Date | Result |
|---|---|---|---|
| Backend engineer | | | |
| Security reviewer | | | |
| Operations engineer | | | |
| Release manager | | | |

**Status:** Not production ready until every checked item has an executed result
attached and every failure is resolved.
