# SendPilot (Repo: SendFlow)

Production-focused Email Sending SaaS scaffold with:

- Laravel 12 REST API (`/backend`)
- Vue 3 + TypeScript dashboard (`/frontend`)
- AWS deployment templates (`/infra`)
- Architecture and runbook docs (`/docs`)

## Completed Build Scope

- Phase 1: Product naming + brand config
- Phase 2: System architecture scaffold
- Phase 3: Folder structure implementation
- Phase 4: Database schema migrations
- Phase 5: Authentication and RBAC (token auth + account roles)
- Phase 9: Email Template Management (CRUD, status control, version history, restore workflow)
- Phase 10: Recipient and Subscriber Management (audience CRUD, list management, lifecycle actions)
- Phase 11: CSV Upload System (recipient/subscriber CSV import with row-level validation and import history)
- Phase 12: Amazon SES Integration (campaign send pipeline, SES webhook event ingestion, suppression updates)
- Phase 13: Queue System with Redis (Redis-backed queue connection, campaign job dispatch routing, worker process segregation)
- Phase 14: Sending Limits and Rate Control (quota service, account-level overrides, send-time enforcement)
- Phase 15: Email Logs and Retry System (email log APIs, retry queue dispatch, retry job execution path)
- Phase 16: Campaign Analytics (campaign/account analytics endpoints for status, events, trends, failures)
- Phase 17: Payment Method Integration (billing APIs for payment methods, defaults, subscription updates, billing summary)
- Phase 18: AWS EC2 Deployment (bootstrap automation with nginx, redis, supervisor, certbot, fail2ban, UFW)
- Phase 19: Supervisor Setup (hardened worker groups + Laravel scheduler process management)
- Phase 20: Domain Authentication SPF/DKIM/DMARC (DNS record generation + verification API flow)
- Phase 21: Security Hardening (global security headers, HTTPS enforcement, API throttling, launch checks)
- Phase 22: Testing and Optimization (infra/security/unit tests + backend optimization/deploy scripts)
- Phase 23: Production Launch (preflight command, launch gate script, production runbook)

## Quick Start

### Backend

```bash
cd backend
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
php artisan queue:work redis --queue=emails-high,emails-bulk,emails-retry,events,analytics --tries=3 --sleep=1 --timeout=120
```

For Amazon SES delivery, install AWS SDK when network access is available:

```bash
cd backend
composer require aws/aws-sdk-php
```

### Frontend

```bash
cd frontend
cp .env.example .env
npm install
npm run dev
```

## Demo Seed Account

- Email: `admin@sendpilot.local`
- Password: `password123`

## API Base

- `http://127.0.0.1:8000/api/v1`
