#!/usr/bin/env bash
# Run on the production host via the existing GitHub Actions deploy job.
set -euo pipefail
host=riffcheck.riffkiller.fun
root="${RIFFKILLER_ROOT:-/var/www/riffkiller}/riff-check"
challenge=/var/lib/letsencrypt
conf="/etc/nginx/sites-enabled/$host.conf"
cert="/etc/letsencrypt/live/$host/fullchain.pem"
key="/etc/letsencrypt/live/$host/privkey.pem"
marker='# Managed by Riff Killer for riffcheck.riffkiller.fun'

if [ "$(id -u)" -ne 0 ]; then
  echo "::error::The production deploy account needs permission to manage the Riff Check Nginx host and certificate." >&2
  exit 1
fi
test -f "$root/index.html"
test -f "$root/example.mp4"
command -v certbot >/dev/null
command -v nginx >/dev/null
case "$root" in
  /[a-zA-Z0-9/_-]*) [[ "$root" =~ ^/[a-zA-Z0-9/_-]+$ ]] ;;
  *) exit 1 ;;
esac

if [ -e "$conf" ] && ! grep -Fxq "$marker" "$conf"; then
  echo "::error::Existing unmanaged Nginx configuration at $conf; leaving it in place." >&2
  exit 1
fi
if [ ! -e "$conf" ] && nginx -T 2>/dev/null | awk -v host="$host" '
  $1 == "server_name" {
    for (i = 2; i <= NF; ++i) {
      sub(/;$/, "", $i)
      if ($i == host) found = 1
    }
  }
  END { exit !found }
'; then
  echo "::error::Nginx already names $host in another configuration." >&2
  exit 1
fi

work="$(mktemp -d /etc/nginx/riffcheck.XXXXXX)"
had_conf=false
if [ -f "$conf" ]; then
  cp -p "$conf" "$work/previous"
  had_conf=true
fi
changed=false
cleanup() {
  local result=$?
  if [ "$result" -ne 0 ] && [ "$changed" = true ]; then
    if [ "$had_conf" = true ]; then
      cp -p "$work/previous" "$conf"
    else
      rm -f "$conf"
    fi
    nginx -t && nginx -s reload
  fi
  rm -rf "$work"
  return "$result"
}
trap cleanup EXIT

write_http() {
  local route=$1
  cat <<NGINX
$marker
server {
    listen 80;
    listen [::]:80;
    server_name $host;

    location ^~ /.well-known/acme-challenge/ {
        root $challenge;
        default_type text/plain;
        try_files \$uri =404;
    }

    location / {
        $route
    }
}
NGINX
}

install_config() {
  if cmp -s "$work/next" "$conf"; then return; fi
  changed=true
  chmod 644 "$work/next"
  mv "$work/next" "$conf"
  nginx -t
  nginx -s reload
}

if [ ! -s "$cert" ] || [ ! -s "$key" ]; then
  install -d -m 755 "$challenge/.well-known/acme-challenge"
  write_http 'return 404;' > "$work/next"
  install_config
  certbot certonly --webroot --webroot-path "$challenge" --cert-name "$host" \
    --non-interactive --agree-tos --domain "$host" --deploy-hook 'nginx -t && nginx -s reload'
fi

write_http "return 301 https://$host\$request_uri;" > "$work/next"
cat >> "$work/next" <<NGINX

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    server_name $host;
    root $root;

    ssl_certificate $cert;
    ssl_certificate_key $key;

    location = / {
        add_header Cache-Control "no-cache";
        try_files /index.html =404;
    }

    location = /example.jpg { try_files \$uri =404; }
    location = /example.mp4 { try_files \$uri =404; }
    location = /example.vtt {
        types { text/vtt vtt; }
        try_files \$uri =404;
    }
    location / { return 404; }
}
NGINX
install_config
echo "::notice::Riff Check HTTPS host ready: $host"
