# FolderSync Cloud

Commercial, multi-tenant cloud backup and recovery for Tally Prime / Tally ERP 9 data and general-purpose Windows folders.

**Status:** Phase 0 — architecture and foundations. No application code yet.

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

- [Architecture overview](docs/architecture/overview.md)
- [Data model](docs/architecture/data-model.md)
- [Backup protocol](docs/architecture/backup-protocol.md)
- [Storage and garbage collection](docs/architecture/storage-and-gc.md)
- [Security model](docs/architecture/security.md)
- [Tally backup strategy](docs/architecture/tally-strategy.md)
- [API conventions](docs/api/conventions.md)
- [Development roadmap](docs/roadmap.md)
- [Architecture decision records](docs/adr/)

## Development

Tooling is provisioned per component as each phase starts. Commands are documented in the component READMEs and in [docs/roadmap.md](docs/roadmap.md).

## License

Proprietary. All rights reserved.
