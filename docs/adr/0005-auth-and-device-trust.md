# ADR-0005: Separate web sessions from device tokens

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

The web portal is a browser SPA; the Windows client is a long-running machine-bound agent. They have different threat models and lifecycles.

## Decision

Use Sanctum stateful cookie sessions with CSRF for the web SPA. Use scoped, expiring, revocable bearer device tokens for the desktop, bound to one tenant and one device, stored with DPAPI/Credential Manager. Staff access uses a separate staff role.

## Consequences

- Browser protections (cookies, CSRF) apply where appropriate.
- Device compromise is contained by scoping and revocation.
- Token rotation and refresh logic are part of the desktop client design.
