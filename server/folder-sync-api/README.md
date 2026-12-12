# FolderSync Cloud API

Laravel 13 REST API for FolderSync Cloud. This service is the authority for users, tenants, permissions, subscriptions, quotas, backup metadata, and storage.

## Requirements

- PHP 8.5 (Laravel 13 supports 8.3–8.5)
- Composer 2
- MySQL 8.4
- Redis 8
- Docker (for local MySQL/Redis/Mailpit) or equivalent local services

## Local setup

```bash
# from the repository root
docker compose -f infra/dev/docker-compose.yml up -d

cd server/folder-sync-api
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

In a second terminal, start the Horizon supervisor:

```bash
php artisan horizon
```

The dashboard is at `http://localhost:8001/horizon` and requires a staff account with the `admin` or `support` role (`StaffRole::canSupport()`). Other staff roles and non-staff users are denied.

On macOS with Homebrew, use the supported PHP version explicitly if the default `php` is newer:

```bash
export PATH="/opt/homebrew/opt/php@8.5/bin:$PATH"
composer install
php artisan serve
```

Local services (see `infra/dev/README.md`):

| Service | Address |
|---------|---------|
| MySQL | `127.0.0.1:3307` |
| Redis | `127.0.0.1:6379` |
| Mailpit SMTP / UI | `127.0.0.1:1025` / http://localhost:8025 |

## Environment variables

All operational settings are read in `config/*.php` and accessed with `config()` in application code. The important project-specific variables in `.env.example` are:

| Variable | Default | Purpose |
|----------|---------|---------|
| `APP_URL`, `FRONTEND_URL` | `http://localhost:8001`, `http://localhost:5173` | API and SPA origins; used for CORS, Sanctum stateful domains, and reset links. `VITE_API_BASE_URL` in `web/.env.local` must match `APP_URL`. |
| `DB_*` | MySQL on `127.0.0.1:3307` | Database connection |
| `REDIS_*` | `127.0.0.1:6379` | Queue, cache, sessions, rate limits, Horizon |
| `QUEUE_CONNECTION` | `redis` | Required by Horizon |
| `LOG_STACK` | `api` | Structured JSON request logs in `storage/logs/api.log` |
| `FS_DEFAULT_PLAN` | `starter` | Plan code assigned to new workspaces |
| `FS_TRIAL_DAYS` | `14` | Initial trial length |
| `FS_BOOTSTRAP_TOKEN_TTL` | `10` | Desktop bootstrap token lifetime in minutes |
| `FS_DEVICE_TOKEN_TTL` | `60` | Device token lifetime in minutes |
| `FS_RATE_LIMIT_AUTH` | `10` | Requests/minute for auth endpoints per IP |
| `FS_RATE_LIMIT_API` | `300` | Requests/minute for authenticated API per user |
| `HORIZON_PREFIX` | `foldersync_horizon:` | Redis key prefix for Horizon |

Never commit a populated `.env`.

## API documentation

- [OpenAPI 3.1 contract](../../docs/api/openapi.yaml)
- [API specification](../../docs/api-specification.md)
- [Conventions](../../docs/api/conventions.md)

## Tests

Create the test database once:

```bash
docker exec foldersync-mysql mysql -uroot -proot \
  -e "CREATE DATABASE IF NOT EXISTS foldersync_test; GRANT ALL ON foldersync_test.* TO 'foldersync'@'%';"
php artisan test
```

Tests run against MySQL (see `phpunit.xml`), not SQLite, so database behavior matches production.

## Structure

```
app/
├── Modules/
│   ├── Auditing/     # append-only audit log
│   ├── Identity/     # auth, tokens, email verification, password reset
│   ├── Tenancy/      # tenants, members, invitations, roles, tenant context
│   └── ...
├── Models/User.php   # global identity
├── Providers/
├── Support/          # request ID, problem details
routes/api.php        # /api/v1
```

Module code is namespaced `App\Modules\<Domain>` and keeps its models, actions, HTTP layer, and policies together.

## API conventions

See [docs/api/conventions.md](../../docs/api/conventions.md). All endpoints are under `/api/v1`; errors are RFC 9457-style problem details with a `code` and `request_id`.

## Multi-tenancy

- Tenant-owned tables carry `tenant_id`.
- `TenantContext` scopes `BelongsToTenant` models for the current request.
- Tenant identity is derived from authenticated membership, never from request input.
- Policies enforce ownership on every tenant resource; the global scope is defense in depth.
