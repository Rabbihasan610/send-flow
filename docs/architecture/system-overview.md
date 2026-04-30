# System Overview

## Core Shape

- Vue SPA calls Laravel API over HTTPS.
- Laravel dispatches sending work to Redis-backed queues.
- Supervisor runs queue workers (`emails-high`, `emails-bulk`, `emails-retry`, `events`, `analytics`).
- Supervisor also runs Laravel scheduler (`schedule:work`) for periodic jobs.
- Amazon SES handles outbound email delivery.
- SES/SNS events post back to webhook endpoints for message lifecycle updates.
- Domain authentication workflow publishes SPF/DKIM/DMARC DNS records and verifies status.

## Multi-Tenancy

- Single database with row-level tenant isolation via `account_id`.
- API middleware enforces account context (`X-Account-Id`).

## Auth and RBAC

- Laravel Sanctum bearer tokens for API auth.
- Account-scoped role membership (`account_members.role_id`).
- Route middleware enforces role access (`role:super_admin,admin`).

## Security and Launch

- Global security middleware applies hardened headers and optional HTTPS enforcement in production.
- API requests are rate-limited with Redis-backed throttling.
- `launch:preflight` command validates production launch readiness.
