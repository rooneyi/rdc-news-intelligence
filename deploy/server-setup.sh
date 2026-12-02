#!/usr/bin/env bash
# À lancer UNE fois sur un VPS Ubuntu/Debian neuf, en root : Docker, pare-feu, swap.
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "Lancer en root (sudo bash deploy/server-setup.sh)"; exit 1; }

if ! command -v docker >/dev/null; then
  curl -fsSL https://get.docker.com | sh
fi
systemctl enable --now docker

# Swap de 4 Go si la machine a peu de RAM (le service ML charge PyTorch).
if [ "$(free -m | awk '/Mem:/{print $2}')" -lt 6000 ] && ! swapon --show | grep -q .; then
  fallocate -l 4G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

if command -v ufw >/dev/null; then
  ufw allow OpenSSH && ufw allow 80/tcp && ufw allow 443/tcp
  ufw --force enable
fi
docker --version && docker compose version
