# Deployment Runbook

## Phase 18: AWS EC2 Deployment

1. Provision Ubuntu EC2 instance and attach least-privilege IAM role (SES + Secrets Manager).
2. Clone repository to `/var/www/sendpilot`.
3. Run bootstrap:
   - `bash infra/aws/ec2-bootstrap.sh`
4. Configure backend `.env` with production values.
5. Configure TLS and Nginx:
   - `infra/nginx/sendpilot.conf`
   - `sudo certbot --nginx -d api.your-domain.com`

## Phase 19: Supervisor Setup

1. Apply Supervisor config:
   - `bash infra/scripts/configure-supervisor.sh`
2. Confirm worker + scheduler processes:
   - `sudo supervisorctl status`
3. Expected processes:
   - `sendpilot-worker-high`
   - `sendpilot-worker-bulk`
   - `sendpilot-worker-events`
   - `sendpilot-scheduler`

## Phase 21 + 22: Security + Optimization

1. Set:
   - `QUEUE_CONNECTION=redis`
   - `SENDFLOW_QUEUE_CONNECTION=redis`
   - `SECURITY_FORCE_HTTPS=true`
   - `SES_WEBHOOK_SECRET=<strong-secret>`
2. Run optimization:
   - `bash infra/scripts/optimize-backend.sh`
3. Deploy:
   - `bash infra/scripts/deploy.sh`

## Phase 23: Production Launch Gate

1. Run preflight:
   - `php artisan launch:preflight`
2. Run external gate checks:
   - `bash infra/scripts/launch-gate.sh`
3. Validate endpoints:
   - `/api/v1/health`
   - `/api/v1/ready`
