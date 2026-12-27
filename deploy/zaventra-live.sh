#!/usr/bin/env bash
# =====================================================================================================
#  ZAVENTRA live video + call relay on your Contabo VPS — next to SKY WIFI TANZANIA, without touching it.
#
#  The website, API and database stay on cPanel. This VPS only runs:
#    • the live video server (LiveKit): the host's phone sends one stream, the server sends each viewer
#      the quality their network can take — no viewer limit
#    • the call relay (coturn): connects voice/video calls on networks that block direct connections
#
#  What it never touches: the Omada Controller, skyradius (/opt/skyradius), RADIUS ports, existing
#  nginx sites (omada.skytanzania.co.tz …). It only ADDS:
#    /opt/zaventra/                          the two containers' settings
#    one nginx file  zaventra.conf           for the live + turn domains only (nginx is backed up first)
#    /etc/letsencrypt/renewal-hooks/deploy/zaventra.sh   reload after certificate renewals
#  Both containers get hard CPU / memory limits and a lower priority, so SKY WIFI always comes first.
#
#  Usage (as root):
#    bash zaventra-live.sh install      install (safe to run again; also removes the earlier full install)
#    bash zaventra-live.sh config       show the lines to paste into config.php on cPanel
#    bash zaventra-live.sh certs        after a DNS change: get certificates + enable HTTPS
#    bash zaventra-live.sh status       containers, memory/CPU use, checks
#    bash zaventra-live.sh update       newest container versions, then restart
#    bash zaventra-live.sh logs [livekit|coturn]
#    bash zaventra-live.sh uninstall    remove the containers + nginx file
# =====================================================================================================
set -euo pipefail
ZV=/opt/zaventra
ENVF=$ZV/settings.env
ACME=/var/www/zaventra-acme
CMD=${1:-help}

say()  { printf '\033[1;35m▶ %s\033[0m\n' "$*"; }
ok()   { printf '\033[1;32m✔ %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m⚠ %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31m✖ %s\033[0m\n' "$*"; exit 1; }
rnd()  { head -c 64 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c "${1:-40}"; }
need_root() { [ "$(id -u)" = 0 ] || die "Run as root: sudo bash $0 $CMD"; }
dc() { (cd "$ZV" && docker compose "$@"); }

# shellcheck disable=SC1090
load_settings() { if [ -f "$ENVF" ]; then . "$ENVF"; fi; }
save_settings() {
  umask 077
  cat > "$ENVF" <<EOF
# ZAVENTRA live server settings — keep this file private (it holds the keys).
APP_DOMAIN=$APP_DOMAIN
LIVE_DOMAIN=$LIVE_DOMAIN
TURN_DOMAIN=$TURN_DOMAIN
CERT_EMAIL=$CERT_EMAIL
PUBLIC_IP=$PUBLIC_IP
LK_KEY=$LK_KEY
LK_SECRET=$LK_SECRET
TURN_SECRET=$TURN_SECRET
EOF
  umask 022
}

detect_ip() { ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src"){print $(i+1); exit}}'; }
resolves_here() { getent ahostsv4 "$1" 2>/dev/null | awk '{print $1}' | grep -x "$PUBLIC_IP" >/dev/null; }
port_busy() { # proto port
  if [ "$1" = udp ]; then [ -n "$(ss -Hlnu "sport = :$2" 2>/dev/null)" ]; else [ -n "$(ss -Hlnt "sport = :$2" 2>/dev/null)" ]; fi
}
ask() { # var prompt default
  local cur=${!1:-}; local def=${cur:-$3}; local v
  if [ -t 0 ]; then read -rp "$2 [$def]: " v || true; fi
  printf -v "$1" '%s' "${v:-$def}"
}

# ---------------- resource budget: SKY WIFI keeps its share ----------------
budget() {
  RAM_MB=$(awk '/MemTotal/{printf "%d", $2/1024}' /proc/meminfo)
  CPUS=$(nproc)
  RESERVE_MB=$(( RAM_MB * 40 / 100 )); [ $RESERVE_MB -lt 2500 ] && RESERVE_MB=2500
  ZMB=$(( RAM_MB - RESERVE_MB ))
  CPU_LIMIT=$(( CPUS > 1 ? CPUS - 1 : 1 ))
  LK_MEM=$(( ZMB * 80 / 100 )); TURN_MEM=$(( ZMB * 15 / 100 ))
  [ $LK_MEM -lt 512 ] && LK_MEM=512; [ $TURN_MEM -lt 128 ] && TURN_MEM=128
  return 0
}

write_configs() {
  mkdir -p "$ZV"/{conf,turncert,backups} "$ACME"

  # one UDP port per CPU core (7882…), plus TCP 7881 for networks that block UDP
  local udp_end=$(( 7882 + CPUS - 1 )); [ $udp_end -lt 7883 ] && udp_end=7883; [ $udp_end -gt 7897 ] && udp_end=7897
  UDP_RANGE="7882-$udp_end"
  local turn_tls=""
  if [ -f "$ZV/turncert/fullchain.pem" ]; then turn_tls="
    - host: $TURN_DOMAIN
      port: 5349
      protocol: tls
      secret: $TURN_SECRET"; fi
  cat > "$ZV/conf/livekit.yaml" <<EOF
port: 7880
rtc:
  tcp_port: 7881
  udp_port: $UDP_RANGE
  use_external_ip: false
  node_ip: $PUBLIC_IP
  turn_servers:
    - host: $TURN_DOMAIN
      port: 3478
      protocol: udp
      secret: $TURN_SECRET$turn_tls
keys:
  $LK_KEY: $LK_SECRET
room:
  auto_create: true
  empty_timeout: 60
  departure_timeout: 20
webhook:
  api_key: $LK_KEY
  urls:
    - https://$APP_DOMAIN/api.php?r=live/webhook
logging:
  level: info
EOF

  # The call relay refuses to relay to this server's own address or private networks, so nobody can use
  # it to reach the Omada Controller or RADIUS.
  {
    echo "listening-port=3478"
    if [ -f "$ZV/turncert/fullchain.pem" ]; then printf 'tls-listening-port=5349\ncert=/certs/fullchain.pem\npkey=/certs/privkey.pem\n'; fi
    cat <<EOF
fingerprint
use-auth-secret
static-auth-secret=$TURN_SECRET
realm=$TURN_DOMAIN
external-ip=$PUBLIC_IP
min-port=40000
max-port=40999
total-quota=2000
stale-nonce=600
no-cli
no-multicast-peers
no-tlsv1
no-tlsv1_1
log-file=stdout
denied-peer-ip=0.0.0.0-0.255.255.255
denied-peer-ip=10.0.0.0-10.255.255.255
denied-peer-ip=100.64.0.0-100.127.255.255
denied-peer-ip=127.0.0.0-127.255.255.255
denied-peer-ip=169.254.0.0-169.254.255.255
denied-peer-ip=172.16.0.0-172.31.255.255
denied-peer-ip=192.168.0.0-192.168.255.255
denied-peer-ip=$PUBLIC_IP
EOF
  } > "$ZV/conf/turnserver.conf"

  cat > "$ZV/docker-compose.yml" <<EOF
# ZAVENTRA live video + call relay. Limits keep SKY WIFI (Omada, RADIUS) safe: lower CPU priority, hard
# memory caps, and the kernel ends these processes first if the server ever runs out of memory.
name: zaventra
x-guard: &guard
  restart: unless-stopped
  cpu_shares: 512
  oom_score_adj: 500
  logging: { driver: json-file, options: { max-size: "20m", max-file: "3" } }
services:
  livekit:
    <<: *guard
    image: livekit/livekit-server:latest
    container_name: zaventra-livekit
    command: --config /etc/livekit.yaml
    ports: [ "127.0.0.1:7880:7880", "7881:7881/tcp", "$UDP_RANGE:$UDP_RANGE/udp" ]
    volumes: [ "./conf/livekit.yaml:/etc/livekit.yaml:ro" ]
    ulimits: { nofile: { soft: 262144, hard: 262144 } }
    mem_limit: ${LK_MEM}m
    cpus: $CPU_LIMIT
  coturn:
    <<: *guard
    image: coturn/coturn:4.6
    container_name: zaventra-coturn
    network_mode: host
    command: -c /etc/coturn/turnserver.conf
    volumes: [ "./conf/turnserver.conf:/etc/coturn/turnserver.conf:ro", "./turncert:/certs:ro" ]
    mem_limit: ${TURN_MEM}m
    cpus: $CPU_LIMIT
EOF
}

# ---------------- host nginx: one file for the two ZAVENTRA domains only ----------------
nginx_file() {
  if [ -d /etc/nginx/sites-available ] && [ -d /etc/nginx/sites-enabled ]; then echo /etc/nginx/sites-available/zaventra.conf; else echo /etc/nginx/conf.d/zaventra.conf; fi
}
cert_of() { [ -f "/etc/letsencrypt/live/$1/fullchain.pem" ] && echo yes || true; }
write_nginx() {
  local f; f=$(nginx_file); local tmp; tmp=$(mktemp)
  {
    echo "# ZAVENTRA live video — written by $ZV/zaventra-live.sh. Only these domains; nothing else on this server uses this file."
    echo 'map $http_upgrade $zv_conn { default upgrade; "" close; }'
    for d in "$LIVE_DOMAIN" "$TURN_DOMAIN"; do
      local body='    location / { return 404; }'
      if [ "$d" = "$LIVE_DOMAIN" ]; then body='    location / {
        proxy_pass http://127.0.0.1:7880;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $zv_conn;
        proxy_set_header Host $host;
        proxy_read_timeout 1d; proxy_send_timeout 1d;
        proxy_buffering off;
    }'; fi
      echo "server {"
      echo "    listen 80;"
      echo "    server_name $d;"
      echo "    location ^~ /.well-known/acme-challenge/ { root $ACME; }"
      if [ -n "$(cert_of "$d")" ]; then
        echo '    location / { return 301 https://$host$request_uri; }'
        echo "}"
        echo "server {"
        echo "    listen 443 ssl http2;"
        echo "    server_name $d;"
        echo "    ssl_certificate /etc/letsencrypt/live/$d/fullchain.pem;"
        echo "    ssl_certificate_key /etc/letsencrypt/live/$d/privkey.pem;"
        echo "    ssl_protocols TLSv1.2 TLSv1.3;"
        echo "    server_tokens off;"
      fi
      echo "$body"
      echo "}"
    done
  } > "$tmp"
  local had=""; if [ -f "$f" ]; then had=yes; cp "$f" "$f.zv-prev"; fi
  install -m 644 "$tmp" "$f"; rm -f "$tmp"
  if [ "$f" = /etc/nginx/sites-available/zaventra.conf ]; then ln -sf "$f" /etc/nginx/sites-enabled/zaventra.conf; fi
  if nginx -t >/dev/null 2>&1; then
    systemctl reload nginx 2>/dev/null || nginx -s reload
    ok "nginx reloaded (your other sites are unchanged)"
  else
    nginx -t || true
    if [ -n "$had" ]; then mv "$f.zv-prev" "$f"; else rm -f "$f" /etc/nginx/sites-enabled/zaventra.conf; fi
    die "nginx did not accept the ZAVENTRA file, so it was removed again. Nothing else was changed."
  fi
}

get_certs() {
  command -v certbot >/dev/null || { say "Installing certbot (certificates only; it does not change nginx)"; apt-get update -qq && apt-get install -y -qq certbot >/dev/null; }
  local missing=()
  for d in "$LIVE_DOMAIN" "$TURN_DOMAIN"; do
    if ! resolves_here "$d"; then missing+=("$d"); continue; fi
    if [ -z "$(cert_of "$d")" ]; then
      certbot certonly --webroot -w "$ACME" -d "$d" --email "$CERT_EMAIL" --agree-tos -n --keep-until-expiring >/dev/null \
        && ok "certificate for $d" || warn "could not get a certificate for $d yet"
    fi
  done
  if [ -n "$(cert_of "$TURN_DOMAIN")" ]; then
    cp -L "/etc/letsencrypt/live/$TURN_DOMAIN/fullchain.pem" "/etc/letsencrypt/live/$TURN_DOMAIN/privkey.pem" "$ZV/turncert/"
    chown -R 65534:65534 "$ZV/turncert"; chmod 600 "$ZV/turncert/privkey.pem"
  fi
  mkdir -p /etc/letsencrypt/renewal-hooks/deploy
  cat > /etc/letsencrypt/renewal-hooks/deploy/zaventra.sh <<EOF
#!/bin/sh
# ZAVENTRA: refresh the call relay's copy of its certificate after renewals, then reload nginx (harmless for other sites).
if [ -f /etc/letsencrypt/live/$TURN_DOMAIN/fullchain.pem ]; then
  cp -L /etc/letsencrypt/live/$TURN_DOMAIN/fullchain.pem /etc/letsencrypt/live/$TURN_DOMAIN/privkey.pem $ZV/turncert/
  chown -R 65534:65534 $ZV/turncert; chmod 600 $ZV/turncert/privkey.pem
  docker restart zaventra-coturn >/dev/null 2>&1 || true
fi
systemctl reload nginx >/dev/null 2>&1 || true
EOF
  chmod 755 /etc/letsencrypt/renewal-hooks/deploy/zaventra.sh
  if [ ${#missing[@]} -gt 0 ]; then
    warn "These names do not point to $PUBLIC_IP yet: ${missing[*]}"
    echo "   Add an A record for each (value $PUBLIC_IP), wait a few minutes, then run:  bash $ZV/zaventra-live.sh certs"
  fi
  return 0
}

install_docker() {
  if command -v docker >/dev/null && docker compose version >/dev/null 2>&1; then ok "Docker already installed — left as it is"; return 0; fi
  local fwd_before; fwd_before=$(iptables -S FORWARD 2>/dev/null | head -1 || true)
  say "Installing Docker"
  if [ ! -f /etc/docker/daemon.json ]; then
    mkdir -p /etc/docker
    echo '{ "log-driver": "json-file", "log-opts": { "max-size": "20m", "max-file": "3" } }' > /etc/docker/daemon.json
  fi
  curl -fsSL https://get.docker.com | sh >/dev/null
  systemctl enable --now docker >/dev/null
  # Docker normally switches the firewall FORWARD policy to DROP. If this server forwarded traffic before
  # (VPN or tunnels for RADIUS / access points), keep it the way it was, also after reboots.
  if [ "$fwd_before" = "-P FORWARD ACCEPT" ] && [ "$(iptables -S FORWARD | head -1)" != "-P FORWARD ACCEPT" ]; then
    mkdir -p /etc/systemd/system/docker.service.d
    printf '[Service]\nExecStartPost=/usr/sbin/iptables -P FORWARD ACCEPT\n' > /etc/systemd/system/docker.service.d/zaventra-keep-forward.conf
    systemctl daemon-reload; iptables -P FORWARD ACCEPT
    ok "kept the firewall FORWARD policy as it was (ACCEPT)"
  fi
  ok "Docker installed"
}

open_firewall() {
  if command -v ufw >/dev/null && ufw status | grep "Status: active" >/dev/null; then
    ufw allow 7881/tcp >/dev/null; ufw allow "${UDP_RANGE/-/:}"/udp >/dev/null
    ufw allow 3478 >/dev/null; ufw allow 5349/tcp >/dev/null; ufw allow 40000:40999/udp >/dev/null
    ok "firewall (ufw): opened the live video and call relay ports"
  fi
}

# The earlier full install (website + database on this VPS) is no longer used: stop those parts.
cleanup_full_install() {
  local old=()
  for c in zaventra-web zaventra-php zaventra-db zaventra-centrifugo; do
    if docker ps -a --format '{{.Names}}' 2>/dev/null | grep -x "$c" >/dev/null; then old+=("$c"); fi
  done
  if [ ${#old[@]} -gt 0 ]; then
    docker rm -f "${old[@]}" >/dev/null
    ok "stopped the earlier website/database containers on this VPS (${old[*]}); cPanel stays the only website"
  fi
  rm -f /etc/cron.d/zaventra
  if [ -d "$ZV/www" ] || [ -d "$ZV/mysql" ]; then
    warn "Old copies are still in $ZV/www and $ZV/mysql. When you're sure you don't need them: rm -rf $ZV/www $ZV/mysql $ZV/sessions $ZV/secrets"
  fi
  return 0
}

print_config() {
  local turns=""; [ -f "$ZV/turncert/fullchain.pem" ] && turns=",turns:$TURN_DOMAIN:5349?transport=tcp"
  cat > "$ZV/config-lines.txt" <<EOF
// ZAVENTRA live video + calls on the Contabo VPS — paste into config.php on cPanel (before the closing ?> if it has one)
define('LIVEKIT_URL', 'wss://$LIVE_DOMAIN');
define('LIVEKIT_API_KEY', '$LK_KEY');
define('LIVEKIT_API_SECRET', '$LK_SECRET');
define('TURN_URLS', 'turn:$TURN_DOMAIN:3478?transport=udp,turn:$TURN_DOMAIN:3478?transport=tcp$turns');
define('TURN_SECRET', '$TURN_SECRET');
EOF
  chmod 600 "$ZV/config-lines.txt"
  echo
  say "Paste these lines into config.php on cPanel (replace any older TURN_URLS / TURN_SECRET lines):"
  echo
  cat "$ZV/config-lines.txt"
  echo
  echo "   (saved in $ZV/config-lines.txt — show again any time with: bash $ZV/zaventra-live.sh config)"
}

do_install() {
  need_root
  command -v apt-get >/dev/null || die "This script is for Ubuntu / Debian servers."
  command -v nginx >/dev/null || die "nginx was not found. This server's existing sites (SKY WIFI) run on nginx; stopping so nothing is changed."
  mkdir -p "$ZV"; cp -f "$0" "$ZV/zaventra-live.sh" 2>/dev/null || true; chmod 700 "$ZV/zaventra-live.sh" 2>/dev/null || true
  load_settings
  PUBLIC_IP=${PUBLIC_IP:-$(detect_ip)}
  [ -n "$PUBLIC_IP" ] || die "Could not find this server's public IP. Run again as: PUBLIC_IP=x.x.x.x bash $0 install"
  echo
  say "ZAVENTRA live video + calls on $PUBLIC_IP (press Enter to keep the value in brackets)"
  ask APP_DOMAIN  "Website on cPanel"     "zaventra.salesmaster.co.tz"
  ask LIVE_DOMAIN "Live video domain"     "live.salesmaster.co.tz"
  ask TURN_DOMAIN "Call relay domain"     "turn.salesmaster.co.tz"
  ask CERT_EMAIL  "Email for SSL certificates" "admin@salesmaster.co.tz"
  LK_KEY=${LK_KEY:-API$(rnd 12)}; LK_SECRET=${LK_SECRET:-$(rnd 48)}; TURN_SECRET=${TURN_SECRET:-$(rnd 40)}
  save_settings

  budget
  say "Memory: ${RAM_MB} MB total → ${RESERVE_MB} MB always kept for SKY WIFI and the system, up to ${ZMB} MB for live video + calls; CPU: ${CPUS} cores (max ${CPU_LIMIT}, lower priority)"
  if [ "$ZMB" -lt 700 ]; then
    warn "This server has little memory left (${ZMB} MB). Live video will work for small audiences; upgrade the VPS as lives grow."
    if [ -t 0 ]; then read -rp "Continue? [y/N] " a; [ "${a,,}" = y ] || exit 1; fi
  fi

  mkdir -p "$ZV/backups"
  ss -Hlntup > "$ZV/backups/ports-before-install.txt" 2>/dev/null || true
  tar czf "$ZV/backups/nginx-before-$(date +%Y%m%d-%H%M%S).tgz" /etc/nginx 2>/dev/null && ok "backed up /etc/nginx"

  if ! docker ps --format '{{.Names}}' 2>/dev/null | grep -E '^zaventra-(livekit|coturn)$' >/dev/null; then
    local busy=()
    for p in 7880 7881 3478 5349; do if port_busy tcp $p; then busy+=("$p/tcp"); fi; done
    for p in 3478 $(seq 7882 7897); do if port_busy udp $p; then busy+=("$p/udp"); fi; done
    if ss -Hlnu 2>/dev/null | awk '{n=split($4,a,":"); p=a[n]+0; if(p>=40000 && p<=40999) f=1} END{exit !f}'; then busy+=("40000-40999/udp"); fi
    [ ${#busy[@]} -eq 0 ] || die "These ports are already used by something else on this server: ${busy[*]}. Nothing was changed. Send me the list and I'll move ZAVENTRA to other ports."
    ok "all live video and call relay ports are free (SKY WIFI ports are not used)"
  fi

  install_docker
  cleanup_full_install
  write_configs
  write_nginx            # HTTP first, so certificates can be issued
  get_certs
  write_configs          # again, now with the certificates found
  write_nginx
  open_firewall

  say "Starting the live video server and call relay"
  dc up -d --remove-orphans
  touch "$ZV/.installed"
  ok "Installed."
  print_config
  do_status
}

do_certs() {
  need_root; load_settings; [ -f "$ZV/.installed" ] || die "Run install first."
  budget; get_certs; write_configs; write_nginx
  dc up -d --remove-orphans >/dev/null; docker restart zaventra-coturn zaventra-livekit >/dev/null
  ok "certificates checked, HTTPS on for every domain that points here"
  print_config
}

do_status() {
  load_settings
  echo; say "ZAVENTRA containers"
  docker ps --filter name=zaventra- --format 'table {{.Names}}\t{{.Status}}' || true
  echo; say "Memory / CPU now"
  mapfile -t ids < <(docker ps -q --filter name=zaventra-); [ ${#ids[@]} -gt 0 ] && docker stats --no-stream --format 'table {{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}' "${ids[@]}" 2>/dev/null || true
  echo; say "Checks"
  curl -fsS -o /dev/null -m 5 http://127.0.0.1:7880 && ok "live video server answers" || warn "live video server not answering"
  for d in "$LIVE_DOMAIN" "$TURN_DOMAIN"; do
    if resolves_here "$d"; then [ -n "$(cert_of "$d")" ] && ok "$d → this server, HTTPS on" || warn "$d → this server, no certificate yet (run: certs)"; else warn "$d does not point to $PUBLIC_IP yet"; fi
  done
  curl -fsS -o /dev/null -m 8 "https://$APP_DOMAIN/api.php?r=config" && ok "cPanel website reachable from here ($APP_DOMAIN)" || warn "could not reach https://$APP_DOMAIN from this server"
  echo; say "SKY WIFI services (should all still be running)"
  systemctl is-active nginx >/dev/null && ok "nginx active" || warn "nginx not active"
  for s in tpeap omada skyradius freeradius; do systemctl cat "$s" >/dev/null 2>&1 && { systemctl is-active "$s" >/dev/null && ok "$s active" || warn "$s not active"; }; done
  docker ps --format '{{.Names}}' 2>/dev/null | grep -viE '^zaventra-' | sed 's/^/   other container running: /' || true
}

do_update() {
  need_root; load_settings; budget; write_configs
  dc pull; dc up -d --remove-orphans; docker image prune -f >/dev/null
  ok "live video server and call relay updated"
}

do_uninstall() {
  need_root
  echo "This stops and removes the ZAVENTRA live video server and call relay, and its nginx file."
  if [ -t 0 ]; then read -rp "Type REMOVE to continue: " a; [ "$a" = REMOVE ] || exit 1; fi
  dc down || true
  rm -f /etc/nginx/sites-enabled/zaventra.conf /etc/nginx/sites-available/zaventra.conf /etc/nginx/conf.d/zaventra.conf /etc/cron.d/zaventra /etc/letsencrypt/renewal-hooks/deploy/zaventra.sh
  nginx -t >/dev/null 2>&1 && systemctl reload nginx
  ok "removed. Take the LIVEKIT_ lines out of config.php on cPanel and lives go back to phone-to-phone."
}

case "$CMD" in
  install) do_install ;;
  config) need_root; load_settings; print_config ;;
  certs) do_certs ;;
  status) do_status ;;
  update) do_update ;;
  logs) docker logs --tail 100 "zaventra-${2:-livekit}" ;;
  uninstall) do_uninstall ;;
  *) sed -n '2,27p' "$0" | sed 's/^# \{0,1\}//' ;;
esac
