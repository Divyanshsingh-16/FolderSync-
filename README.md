# FolderSync Cloud

Commercial, multi-tenant cloud backup and recovery for Tally Prime / Tally ERP 9 data and general-purpose Windows folders.

**Status:** Backend, web portal and Windows client source are implemented. Runtime verification on Windows, live Supabase/MySQL 8.4 deployments and recovery drills are still outstanding; see `docs/current-project-audit.md`.

## Repository layout

| Path | Contents |
|------|----------|
| `desktop/` | Windows client: WPF UI, Windows service, shared core (.NET 10) |
| `server/` | Laravel REST API, queue workers, database migrations |
| `web/` | React + TypeScript + Tailwind web application |
| `docs/` | Architecture, ADRs, API conventions, runbooks |
| `infra/` | Deployment, Docker Compose, Nginx, systemd units |

## Technology stack

- **Windows client:** C# / .NET 10, WPF + MVVM, CommunityToolkit.Mvvm, Windows service with Microsoft.Extensions.Hosting, SQLite + EF Core, HttpClientFactory, Serilog, DPAPI / Credential Manager.
- **Backend:** Laravel 13 (see ADR-0003), MySQL 8.4 LTS, Redis, Horizon, Sanctum, REST API.
- **Web:** React, TypeScript, Tailwind CSS.
- **Storage:** VPS local disk as primary, S3-compatible object storage as offsite copy, SHA-256 content addressing, chunk-level deduplication, Zstandard compression, immutable snapshot manifests.

## Documentation

Start with the [documentation index](docs/README.md).

Primary design documents:

- [System architecture](docs/system-architecture.md)
- [Database design](docs/database-design.md)
- [API specification](docs/api-specification.md)
- [Desktop architecture](docs/desktop-architecture.md)
- [Backup engine design](docs/backup-engine-design.md)
- [Storage architecture](docs/storage-architecture.md)
- [Security architecture](docs/security-architecture.md)
- [Development roadmap](docs/development-roadmap.md)

Supporting documents: [architecture overview](docs/architecture/overview.md), [OpenAPI 3.1 contract](docs/api/openapi.yaml), [API conventions](docs/api/conventions.md), [ADRs](docs/adr/), and the condensed [phase roadmap](docs/roadmap.md).

## Development

Tooling is provisioned per component as each phase starts. Commands are documented in the component READMEs and in [docs/roadmap.md](docs/roadmap.md).

## License

Proprietary. All rights reserved.
