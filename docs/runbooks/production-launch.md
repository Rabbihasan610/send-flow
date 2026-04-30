# Production Launch Runbook

## Phase 23 Objective

Perform a controlled launch with hard gating on infrastructure, security, queueing, and readiness.

## Launch Steps

1. Deploy latest release:
   - `bash infra/scripts/deploy.sh`
2. Run backend optimization:
   - `bash infra/scripts/optimize-backend.sh`
3. Run preflight checks:
   - `php artisan launch:preflight`
4. Run external gate checks:
   - `bash infra/scripts/launch-gate.sh`
5. Verify worker fleet:
   - `sudo supervisorctl status`
6. Verify domain auth posture:
   - Call `/api/v1/accounts/current/domain-identities/{id}/verify` for critical sending domains.
7. Smoke test:
   - Send one internal campaign and verify event ingestion.

## Rollback Triggers

- `/api/v1/ready` returns non-200.
- Queue workers unstable/restarting repeatedly.
- SES webhook ingestion failures spike.
- Campaign send failure rate exceeds threshold.

## Rollback Actions

1. Put backend in maintenance mode.
2. Re-deploy previous known-good release.
3. Restart Supervisor workers.
4. Re-run readiness and health checks.
