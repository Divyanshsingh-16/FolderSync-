# Local development infrastructure

Starts MySQL 8.4, Redis 8, and Mailpit for backend development.

```bash
docker compose -f infra/dev/docker-compose.yml up -d
```

Default connection values:

| Service | Value |
|---------|-------|
| MySQL | `127.0.0.1:3307`, database `foldersync`, user `foldersync`, password `secret` |
| Redis | `127.0.0.1:6379` |
| Mailpit SMTP | `127.0.0.1:1025` |
| Mailpit UI | http://localhost:8025 |

These credentials are for local development only and must never be used in production.

The Windows desktop client requires a Windows machine or VM; it cannot be built or run on macOS.
