# Security Hardening Checklist

## Transport + Edge

- Enforce HTTPS with TLS 1.2+ and HSTS (`SECURITY_FORCE_HTTPS=true`, `SECURITY_FORCE_HSTS=true`).
- Redirect all HTTP traffic to HTTPS in Nginx.
- Use valid ACME certificate (certbot) and auto-renew.
- Restrict ingress with UFW (`OpenSSH`, `Nginx Full` only).

## Application Security

- Keep `APP_DEBUG=false` in production.
- Set `SES_WEBHOOK_SECRET` and validate webhook requests.
- Apply security headers globally:
  - `X-Frame-Options`
  - `X-Content-Type-Options`
  - `Referrer-Policy`
  - `Permissions-Policy`
  - optional `Content-Security-Policy`
- Use API rate limiting (`SECURITY_API_RATE_LIMIT_PER_MINUTE`).

## IAM + Secrets

- Use IAM instance profile with least privilege.
- Store secrets in AWS Secrets Manager/SSM, not committed files.
- Rotate webhook/API secrets regularly.

## Operations

- Enable fail2ban and automatic security patching.
- Enable Supervisor for queue workers and scheduler.
- Run `php artisan launch:preflight` before each production launch.
- Monitor bounce/complaint rates and suppression growth for abuse signals.
