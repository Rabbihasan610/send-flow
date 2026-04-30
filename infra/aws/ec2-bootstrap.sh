#!/usr/bin/env bash
set -euo pipefail

export DEBIAN_FRONTEND=noninteractive

sudo apt update
sudo apt install -y nginx redis-server supervisor unzip git curl ca-certificates \
  fail2ban ufw certbot python3-certbot-nginx

# PHP 8.2 stack (example; align with your AMI package source)
sudo apt install -y php8.2 php8.2-fpm php8.2-cli php8.2-mysql php8.2-curl php8.2-xml php8.2-mbstring php8.2-zip php8.2-redis

curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

sudo systemctl enable --now redis-server
sudo systemctl enable --now nginx
sudo systemctl enable --now supervisor
sudo systemctl enable --now fail2ban

# Conservative baseline firewall rules.
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw --force enable

echo "EC2 bootstrap complete with nginx, redis, supervisor, fail2ban, certbot, and UFW."
