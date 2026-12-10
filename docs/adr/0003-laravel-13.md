# ADR-0003: Use Laravel 13 for the greenfield backend

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

The original stack specified Laravel 12 initially with Laravel 13 evaluated before production. As of December 2026, Laravel 13 (released March 2026) is the current stable release. Laravel 12 no longer receives bug fixes (ended August 2026) and only receives security fixes until February 2027.

## Decision

Start the greenfield backend on Laravel 13 with PHP 8.4/8.5. Re-evaluate only if a required third-party package does not support 13.

## Consequences

- Current bug-fix support and a longer security runway.
- Slightly newer ecosystem; verify package compatibility at scaffold time.
- Documentation and dependencies must target 13, not 12.
