# EC2 Setup Runbook

## Phase 18: AWS EC2 Deployment

1. Launch Ubuntu LTS EC2 instance.
2. Attach IAM role with SES + Secrets Manager/SSM read access.
3. Open security group ports:
   - `22` (restricted source)
   - `80`
   - `443`
4. Clone repository:
   - `git clone <repo> /var/www/sendpilot`
5. Bootstrap host:
   - `bash /var/www/sendpilot/infra/aws/ec2-bootstrap.sh`
6. Configure backend env:
   - `/var/www/sendpilot/backend/.env`
7. Configure nginx:
   - `/var/www/sendpilot/infra/nginx/sendpilot.conf`
8. Issue TLS cert:
   - `sudo certbot --nginx -d api.your-domain.com`
9. Continue with deployment runbook.
