#!/usr/bin/env bash
# Install or upgrade OSCam Panel on Ubuntu 22.04+.
# Usage: sudo ./install.sh [port]
set -euo pipefail
[ "$(id -u)" = 0 ] || { echo "Run with sudo: sudo ./install.sh" >&2; exit 1; }
SRC=$(cd "$(dirname "$0")" && pwd)
DEST=/opt/oscam-panel
SITE=/etc/nginx/sites-available/oscam-panel
[ "$SRC" != "$DEST" ] || { echo "Run the installer from the unpacked folder, not from $DEST" >&2; exit 1; }
PORT=${1:-}
[[ $PORT =~ ^[0-9]*$ ]] || { echo "Port must be a number" >&2; exit 1; }
[ -n "$PORT" ] || PORT=$(sed -nE 's/.*listen ([0-9]+) ssl.*/\1/p' "$SITE" 2>/dev/null | head -n1 || true)
PORT=${PORT:-443}
svc() { if [ -d /run/systemd/system ]; then systemctl "$2" "$1"; else service "$1" "$2"; fi; }

echo "== Packages"
apt-get update -qq
DEBIAN_FRONTEND=noninteractive apt-get install -y -qq nginx php-fpm php-cli php-sqlite3 php-curl php-mbstring php-xml openssl cron certbot python3-certbot-nginx >/dev/null
PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')

if [ -f "$DEST/config.php" ]; then
    BACKUP=/var/backups/oscam-panel-$(date +%Y%m%d-%H%M%S).tar.gz
    rm -f /etc/cron.d/oscam-panel
    (umask 077; tar czf "$BACKUP" -C "$DEST" config.php data)
    echo "== Existing data saved to $BACKUP"
fi

echo "== Files"
mkdir -p "$DEST/data"
rm -rf "$DEST/src" "$DEST/public" "$DEST/bin" "$DEST/deploy"
cp -r "$SRC/src" "$SRC/public" "$SRC/bin" "$SRC/deploy" "$SRC/README.md" "$DEST/"
php "$DEST/bin/panel" init

chown -R root:root "$DEST"
chmod -R u=rwX,go=rX "$DEST"
chown root:www-data "$DEST/config.php"; chmod 640 "$DEST/config.php"
chown -R www-data:www-data "$DEST/data"; chmod 700 "$DEST/data"

runuser -u www-data -- php "$DEST/bin/panel" first-admin
chmod 755 "$DEST/deploy/panel-root"
install -d -o root -g root -m 755 /var/lib/oscam-panel
install -d -o www-data -g www-data -m 700 /var/lib/oscam-panel/requests

# set once from the REPO file; updates never change it
if [ ! -s /var/lib/oscam-panel/repo ] && [ -s "$SRC/REPO" ]; then
    head -n1 "$SRC/REPO" | tr -d '\r' > /var/lib/oscam-panel/repo; chmod 644 /var/lib/oscam-panel/repo
fi

echo "== Web server"
if [ ! -e "$SITE" ] && [ ! -e /etc/nginx/sites-enabled/oscam-panel ]; then  # never overwrite an existing setup
    CERT=/etc/ssl/certs/oscam-panel.pem KEY=/etc/ssl/private/oscam-panel.key
    [ -f "$CERT" ] || openssl req -x509 -newkey rsa:2048 -nodes -days 825 -subj "/CN=$(hostname)" -keyout "$KEY" -out "$CERT" 2>/dev/null
    sed -e "s/listen 443 ssl;/listen $PORT ssl;/" -e "s/server_name .*;/server_name _;/" \
        -e "s|ssl_certificate  .*;|ssl_certificate $CERT;|" -e "s|ssl_certificate_key .*;|ssl_certificate_key $KEY;|" \
        -e "s|/run/php/php-fpm.sock|/run/php/php$PHPV-fpm.sock|" "$DEST/deploy/nginx.conf" > "$SITE"
    ln -sf "$SITE" /etc/nginx/sites-enabled/oscam-panel
fi
sed -i -E "s/listen [0-9]+ ssl;/listen $PORT ssl;/" "$SITE" 2>/dev/null || true
cp "$DEST/deploy/cron.d-oscam-panel" /etc/cron.d/oscam-panel
chmod 644 /etc/cron.d/oscam-panel
nginx -t -q
svc "php$PHPV-fpm" restart
svc nginx restart
svc cron restart

if [ -d /run/systemd/system ]; then
    cp "$DEST"/deploy/oscam-panel-ops.{path,service} /etc/systemd/system/
    systemctl daemon-reload
    systemctl enable -q --now oscam-panel-ops.path
    "$DEST/deploy/panel-root" info
else
    echo "No systemd: the certificate button will not work."
fi

if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then ufw allow "$PORT/tcp" >/dev/null; ufw allow 80/tcp >/dev/null; fi
SUFFIX=; [ "$PORT" = 443 ] || SUFFIX=":$PORT"
echo "Done. Open https://$(hostname -I | awk '{print $1}')$SUFFIX  (self-signed certificate: the browser warns once)"
