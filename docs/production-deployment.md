# Production deployment guide (runbook)

This is a deployment **runbook**, not a claim of production readiness. Every
verification step must be executed on the target environment and recorded in
[the release checklist](release-checklist.md) before release.

## Architecture

```
Internet ──HTTPS── Nginx ──PHP-FPM── Laravel (API + web portal assets)
                         │
                         ├── MySQL 8.4 (tenants, billing, metadata)
                         ├── Redis (cache, queue, Horizon, scheduler locks)
                         ├── Private VPS storage (blobs, outside web root)
                         └── S3 (verified replicas)
Windows devices ──HTTPS── API   |   Worker Service (named-pipe IPC with WPF)
```

## 1. VPS baseline

- Ubuntu 24.04 LTS, non-root deploy user, SSH keys only, firewall allowing 80/443 and SSH.
- Install PHP 8.5 with `fpm`, `mysql`, `redis`, `zstd`, `intl`, `bcmath`, `gd`, `zip`, `curl`.
  The `zstd` extension is mandatory: `php -m | grep -i zstd`.
- Install MySQL 8.4, Redis 7, Nginx, and Certbot.
- Time synchronisation (chrony/systemd-timesyncd) is required for webhook signature tolerance,
  token expiry and retention windows.

## 2. Application

```bash
sudo -u deploy git clone <repo> /srv/foldersync
cd /srv/foldersync/server/folder-sync-api
composer install --no-dev --prefer-dist --optimize-autoloader
cp .env.example .env
php artisan key:generate
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan storage:link
```

Required environment values: `APP_ENV=production`, `APP_DEBUG=false`,
`APP_URL=https://api.example.com`, `FRONTEND_URL=https://app.example.com`,
`DB_*`, `REDIS_*`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`,
`SESSION_DRIVER=redis`, `SESSION_SECURE_COOKIE=true` (HTTPS only),
`FS_STORAGE_PATH=/srv/foldersync/private/blobs`,
`FS_S3_DISK=s3`, provider keys (`RAZORPAY_*`, `STRIPE_*`) and webhook secrets.

For Supabase S3-compatible private buckets also set `AWS_ENDPOINT` to the
project's S3 endpoint (for example `https://<project>.storage.supabase.co/storage/v1/s3`),
`AWS_BUCKET`, `AWS_DEFAULT_REGION`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`,
and `AWS_USE_PATH_STYLE_ENDPOINT=true`. Keep `AWS_URL` empty unless a public object
URL is required; the bucket must remain private and restores are served through the API.

Never place `FS_STORAGE_PATH` under the Nginx document root.

## 3. Storage permissions

```bash
sudo mkdir -p /srv/foldersync/private/blobs
sudo chown -R deploy:www-data /srv/foldersync/private
sudo find /srv/foldersync/private -type d -exec chmod 750 {} +
sudo find /srv/foldersync/private -type f -exec chmod 640 {} +
sudo chown -R deploy:www-data /srv/foldersync/server/folder-sync-api/storage \
  /srv/foldersync/server/folder-sync-api/bootstrap/cache
```

Nginx serves only `web/dist` (portal) and proxies `/api` to PHP-FPM. Deny
direct access to hidden files and the private storage path.

## 4. Nginx + PHP-FPM + HTTPS

- PHP-FPM pool: `pm=ondemand`, `pm.max_children` sized to RAM, `listen=unix:/run/php/foldersync.sock`.
- Nginx: HTTP → HTTPS redirect, TLS 1.2/1.3, HSTS, `client_max_body_size` matching
  `FS_MAX_CHUNK_BYTES`, `fastcgi_read_timeout` above upload duration.
- Obtain certificates with Certbot and configure automatic renewal.

## 5. Queue workers, scheduler and Horizon

```bash
sudo systemctl enable --now redis-server
php artisan horizon   # supervise with systemd; Horizon requires admin/support staff role
* * * * * cd /srv/foldersync/server/folder-sync-api && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled work: due backups (5m), retention (02:00), GC (03:00), grace expiry
(01:30), interrupted sync recovery (hourly). Configure Horizon supervisors and
notifications in `config/horizon.php`.

## 6. Database backups and disaster recovery

- Nightly logical dumps: `mysqldump --single-transaction --routines --triggers foldersync`.
- Store dumps encrypted, off-host, with a tested restore drill.
- Record the recovery point objective and recovery time objective; test them.
- Never delete customer data when a subscription expires. Retention only marks
  snapshots expired; GC acts after the configured grace period and honours legal holds.

## 7. Integrity and replication

- Verify `X-Restored-Sha256` against the manifest during every restore drill.
- Replicas are written by `ReplicateChunk`; `RestoreService` falls back to S3
  only after checking the replica checksum.
- Simulate a primary disk loss: remove a blob, restore a file, confirm the hash.
- Simulate an S3 outage: confirm backups continue and replicas queue for retry.

## 8. Windows clients

```powershell
dotnet publish desktop/src/FolderSync.Worker/FolderSync.Worker.csproj -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -o publish/worker
dotnet publish desktop/src/FolderSync.App/FolderSync.App.csproj -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -o publish/app
```

Install and register the service as described in
`desktop/docs/windows-service-install.md`. Updates must stop the service,
replace the binaries, and restart; uninstall leaves SQLite state intact until
explicitly removed.

## 9. Verification required before release

Run the full suites and record results in the checklist:

```bash
cd server/folder-sync-api
php artisan test --compact
composer audit

cd ../../web
npm run build && npm test && npm run lint

cd ../desktop
~/.dotnet/dotnet build -c Release && ~/.dotnet/dotnet test --no-build
```

Then execute, on the target environment: authentication/authorization/tenant
isolation tests, file access tests, restore integrity drill, large upload,
interrupted transfer, concurrent devices, large history, S3 outage and storage
capacity tests. A phase is not complete until those results are recorded.
