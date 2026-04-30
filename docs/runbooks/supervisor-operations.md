# Supervisor Operations Runbook

## Phase 19: Supervisor Setup

## Install / Update

1. Apply config:
   - `bash infra/scripts/configure-supervisor.sh`
2. Confirm process states:
   - `sudo supervisorctl status`

## Managed Programs

- `sendpilot-worker-high`
- `sendpilot-worker-bulk`
- `sendpilot-worker-events`
- `sendpilot-scheduler`

## Common Commands

- Restart one worker group:
  - `sudo supervisorctl restart sendpilot-worker-bulk:*`
- Restart all:
  - `sudo supervisorctl restart sendpilot-workers:*`
- Tail logs:
  - `tail -f /var/log/supervisor/sendpilot-worker-bulk.log`
  - `tail -f /var/log/supervisor/sendpilot-scheduler.log`
