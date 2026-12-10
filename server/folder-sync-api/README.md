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
php artisan migrate
php artisan serve
```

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
