#!/usr/bin/env bash
# =============================================================================
# setup-nat-vps.sh — Setup JASTIP (Laravel 13) di VPS NAT baru, SATU perintah.
#
# Dijalankan sebagai root di VPS Ubuntu yang masih kosong:
#
#   curl -fsSL -o /tmp/jastip-setup.sh \
#     https://raw.githubusercontent.com/masmbull/jastip/<BRANCH>/deploy/setup-nat-vps.sh
#   bash /tmp/jastip-setup.sh --ssh-pubkey 'ssh-ed25519 AAAA... jastip-vps-deploy'
#
# Yang dilakukan (idempoten — aman dijalankan ulang):
#   1. Swap 1G + paket dasar (nginx, mysql, php8.5, composer, rsync, git)
#   2. PHP 8.5 + batas upload (foto packing 8x5MB) + Composer
#   3. MySQL: database + user aplikasi (password dihasilkan otomatis)
#   4. Node.js + Chrome headless + Puppeteer (wajib untuk invoice PDF)
#   5. nginx; TLS dihentikan di depan (Caddy penyedia / proxy 80-443)
#   6. Clone repo, .env produksi, APP_KEY, migrasi, seeder, akun admin
#   7. Pasang SSH public key untuk GitHub Actions (deploy otomatis)
#   8. Verifikasi: renderer invoice + uji /up lokal dan https://domain
#
# Opsi:
#   --ssh-pubkey '<pubkey>'  public key user CI (kosongkan = lewati, CI belum bisa deploy)
#   --branch <nama>          branch yang di-clone (default: main)
#   --domain <host>          domain (default: nitipdiend.web.id)
#   --web-ports <a,b>        port NAT tambahan yang juga dilayani (default: 51180)
#   --ci-user <user>         user SSH untuk GitHub Actions (default: root)
#
# Catatan: pakai cache-buster saat mengunduh supaya tidak kena cache CDN:
#   curl -fsSL -o /tmp/jastip-setup.sh \
#     "https://raw.githubusercontent.com/masmbull/jastip/main/deploy/setup-nat-vps.sh?$(date +%s)"
# =============================================================================
set -euo pipefail

APP_PATH="${APP_PATH:-/var/www/jastip}"
APP_DOMAIN="${APP_DOMAIN:-nitipdiend.web.id}"
REPO_URL="${REPO_URL:-https://github.com/masmbull/jastip.git}"
REPO_BRANCH="${REPO_BRANCH:-main}"
DB_NAME="${DB_NAME:-jastip}"
DB_USER="${DB_USER:-jastip}"
WEB_PORTS="${WEB_PORTS:-51180}"
CI_USER="${CI_USER:-root}"
SSH_PUBKEY=""

while [ $# -gt 0 ]; do
  case "$1" in
    --ssh-pubkey) SSH_PUBKEY="${2:?--ssh-pubkey butuh nilai}"; shift 2 ;;
    --branch)     REPO_BRANCH="${2:?--branch butuh nilai}"; shift 2 ;;
    --domain)     APP_DOMAIN="${2:?--domain butuh nilai}"; shift 2 ;;
    --web-ports)  WEB_PORTS="${2:?--web-ports butuh nilai}"; shift 2 ;;
    --ci-user)    CI_USER="${2:?--ci-user butuh nilai}"; shift 2 ;;
    -h|--help)    sed -n '2,31p' "$0"; exit 0 ;;
    *) echo "ARGUMEN TIDAK DIKENAL: $1" >&2; exit 1 ;;
  esac
done

say()  { printf '\n==> %s\n' "$*"; }
ok()   { printf '    OK  %s\n' "$*"; }
warn() { printf '    PERINGATAN: %s\n' "$*" >&2; }
die()  { printf '\n    GAGAL: %s\n' "$*" >&2; exit 1; }
trap 'printf "\n    GAGAL di baris %s: %s (exit %s)\n" "$LINENO" "$BASH_COMMAND" "$?" >&2' ERR

[ "$(id -u)" -eq 0 ] || die "jalankan sebagai root, mis.: sudo bash /tmp/jastip-setup.sh ..."

export DEBIAN_FRONTEND=noninteractive
START_TS="$(date +%s)"
ENV_FILE="$APP_PATH/.env"

# Penanda versi: kalau baris ini tidak muncul di layar, file yang dijalankan
# adalah versi lama (cache CDN) — unduh ulang dengan cache-buster.
SETUP_REV="2026-12-11.2-timeout"
printf 'setup-nat-vps rev %s\n' "$SETUP_REV"

# -----------------------------------------------------------------------------
say "1/8 Paket dasar + swap"
apt-get update -y

# Pasang nginx TANPA auto-start (policy-rc.d). Dua alasan:
#  - konfigurasi site belum dibuat (langkah 5);
#  - di VPS yang sudah punya Caddy di :80, start bawaan nginx pasti gagal dan
#    membuat instalasi paket ikut gagal.
POLICY_BACKUP=""
if [ -e /usr/sbin/policy-rc.d ]; then
  POLICY_BACKUP="/usr/sbin/policy-rc.d.jastip-bak"
  mv /usr/sbin/policy-rc.d "$POLICY_BACKUP"
fi
cat > /usr/sbin/policy-rc.d <<'POLICY'
#!/bin/sh
# jastip-setup: blokir auto-start service saat instalasi paket
exit 101
POLICY
chmod +x /usr/sbin/policy-rc.d
apt-get install -y --no-install-recommends \
  ca-certificates curl git gnupg unzip rsync sudo openssl iproute2 \
  software-properties-common nginx
rm -f /usr/sbin/policy-rc.d
if [ -n "$POLICY_BACKUP" ]; then
  # Backup yang berisi penanda jastip-setup = sisa run sebelumnya yang gagal
  # di tengah — jangan dipulihkan, cukup dibuang.
  if grep -q 'jastip-setup' "$POLICY_BACKUP" 2>/dev/null; then
    rm -f "$POLICY_BACKUP"
  else
    mv "$POLICY_BACKUP" /usr/sbin/policy-rc.d
  fi
fi
timedatectl set-timezone Asia/Jakarta 2>/dev/null || true

# VPS NAT 2GB: swap 1G mencegah OOM saat Chrome render invoice.
if ! swapon --show=NAME --noheadings 2>/dev/null | grep -q .; then
  fallocate -l 1G /swapfile 2>/dev/null || dd if=/dev/zero of=/swapfile bs=1M count=1024
  chmod 600 /swapfile
  mkswap /swapfile >/dev/null
  swapon /swapfile
  grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
  ok "swap 1G aktif"
fi

# -----------------------------------------------------------------------------
say "2/8 PHP 8.5 + Composer"

php85_available() {
  apt-cache policy php8.5-fpm 2>/dev/null | awk '/Candidate:/ && $2 != "(none)" {print "yes"}'
}

if [ -z "$(php85_available)" ]; then
  echo "    php8.5 tidak ada di repo bawaan; menambah PPA ondrej/php ..."
  add-apt-repository -y ppa:ondrej/php || true
  apt-get update -y || true
fi
[ -n "$(php85_available)" ] || die "php8.5-fpm tidak tersedia di repo OS ini. Laravel 13 wajib PHP >= 8.5 — hubungi support VPS atau upgrade OS."

PHP_VER="8.5"
apt-get install -y --no-install-recommends \
  "php${PHP_VER}-fpm" "php${PHP_VER}-cli" "php${PHP_VER}-mysql" "php${PHP_VER}-mbstring" \
  "php${PHP_VER}-xml" "php${PHP_VER}-curl" "php${PHP_VER}-zip" "php${PHP_VER}-gd" \
  "php${PHP_VER}-bcmath" "php${PHP_VER}-intl" "php${PHP_VER}-sqlite3" "php${PHP_VER}-readline"
update-alternatives --set php "/usr/bin/php${PHP_VER}" >/dev/null
php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);' || die "PHP CLI $(php -r 'echo PHP_VERSION;') < 8.5"
ok "PHP $(php -r 'echo PHP_VERSION;')"

# Batas upload: foto packing boleh 8 x 5MB dalam satu request.
# .user.ini di repo menimpa nilai ini untuk script web; conf.d untuk CLI.
cat > "/etc/php/${PHP_VER}/fpm/conf.d/99-jastip-uploads.ini" <<'INI'
; Dikelola oleh deploy/setup-nat-vps.sh
upload_max_filesize = 10M
post_max_size = 45M
max_file_uploads = 20
memory_limit = 512M
max_execution_time = 120
INI

if ! command -v composer >/dev/null 2>&1; then
  echo "    memasang Composer (getcomposer.org -> paket Ubuntu -> rilis GitHub)..."
  if curl -fsSL --connect-timeout 8 --max-time 120 https://getcomposer.org/installer \
      -o /tmp/composer-setup.php \
    && php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet; then
    rm -f /tmp/composer-setup.php
  else
    rm -f /tmp/composer-setup.php
    echo "    getcomposer.org gagal/lambat — mencoba sumber lain..."
    apt-get install -y --no-install-recommends composer || true
    if ! command -v composer >/dev/null 2>&1; then
      curl -fsSL --connect-timeout 8 --max-time 180 \
        -o /usr/local/bin/composer \
        https://github.com/composer/composer/releases/latest/download/composer.phar \
        && chmod +x /usr/local/bin/composer || true
    fi
  fi
fi
command -v composer >/dev/null 2>&1 \
  || die "Composer gagal dipasang dari ketiga sumber — cek koneksi keluar ke getcomposer.org / github.com"
ok "Composer $(composer --version 2>/dev/null | head -1)"

# -----------------------------------------------------------------------------
say "3/8 MySQL"

if ! command -v mysql >/dev/null 2>&1; then
  apt-get install -y --no-install-recommends mysql-server \
    || apt-get install -y --no-install-recommends mariadb-server
fi
systemctl enable --now mysql >/dev/null 2>&1 || systemctl enable --now mariadb >/dev/null 2>&1 || true
for _ in $(seq 1 30); do
  mysql -e "SELECT 1" >/dev/null 2>&1 && break
  sleep 1
done
mysql -e "SELECT 1" >/dev/null 2>&1 || die "MySQL tidak merespons setelah 30 detik"

# Password DB: baru kalau belum ada .env; kalau .env sudah ada, ikuti isinya
# supaya MySQL dan .env tidak pernah mismatch saat script dijalankan ulang.
# Ambil sisanya setelah TANDA PERTAMA '=' supaya password berisi '=' tetap utuh.
if [ -f "$ENV_FILE" ]; then
  DB_PASS="$(awk '/^DB_PASSWORD=/{sub(/\r$/, ""); sub(/^DB_PASSWORD=/, ""); print; exit}' "$ENV_FILE")"
fi
DB_PASS="${DB_PASS:-$(openssl rand -hex 16)}"
DB_PASS_SQL="${DB_PASS//\'/\'\'}"

mysql -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS_SQL}';"
mysql -e "ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS_SQL}';"
mysql -e "GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost'; FLUSH PRIVILEGES;"
ok "database ${DB_NAME} + user ${DB_USER}"

# -----------------------------------------------------------------------------
say "4/8 Node.js + Chrome headless (render invoice PDF)"

node_ok() {
  command -v node >/dev/null 2>&1 \
    && [ "$(node -p 'process.versions.node.split(".")[0]' 2>/dev/null || echo 0)" -ge 18 ]
}

if ! node_ok; then
  apt-get install -y --no-install-recommends nodejs npm || true
fi
if ! node_ok; then
  echo "    Node >= 18 belum tersedia; memasang Node 22 via NodeSource ..."
  if curl -fsSL https://deb.nodesource.com/setup_22.x | bash -; then
    apt-get update -y || true
    apt-get install -y --no-install-recommends nodejs npm || true
  fi
  node_ok || rm -f /etc/apt/sources.list.d/nodesource.list
fi
node_ok || die "Node.js >= 18 gagal dipasang otomatis. Install manual lalu jalankan ulang script ini."
ok "Node $(node -v)"

# Dependensi runtime Chrome. Daftar per paket supaya nama yang berganti antar
# rilis Ubuntu tidak menggagalkan seluruh instalasi.
CHROME_DEPS=(
  libasound2t64 libatk1.0-0 libatk-bridge2.0-0 libcairo2 libcups2 libdbus-1-3
  libexpat1 libfontconfig1 libgbm1 libglib2.0-0 libgtk-3-0 libnspr4 libnss3
  libpango-1.0-0 libpangocairo-1.0-0 libstdc++6 libx11-6 libx11-xcb1 libxcb1
  libxcomposite1 libxcursor1 libxdamage1 libxext6 libxfixes3 libxi6 libxkbcommon0
  libxrandr2 libxrender1 libxss1 libxtst6 libdrm2 fonts-liberation wget
)
if ! apt-get install -y --no-install-recommends "${CHROME_DEPS[@]}" >/dev/null 2>&1; then
  echo "    sebagian paket dependensi Chrome tidak cocok; mencoba satu per satu ..."
  for dep in "${CHROME_DEPS[@]}"; do
    apt-get install -y --no-install-recommends "$dep" >/dev/null 2>&1 \
      || echo "    (lewati: $dep)"
  done
fi

# Puppeteer HARUS global: node_modules project tidak ikut ter-deploy, dan
# Browsershot mencari modul 'puppeteer' lewat NODE_PATH=$(npm root -g).
# timeout inti supaya unduhan yang macet mati dengan pesan jelas, bukan diam.
export PUPPETEER_CACHE_DIR=/opt/puppeteer
mkdir -p "$PUPPETEER_CACHE_DIR"
echo "    memasang Puppeteer + Chrome (~150MB, bisa beberapa menit)..."
timeout 900 npm install -g puppeteer >/dev/null
timeout 900 npx --yes puppeteer browsers install chrome >/dev/null
chmod -R a+rX "$PUPPETEER_CACHE_DIR"

CHROME_REAL="$(find "$PUPPETEER_CACHE_DIR/chrome" -type f -name chrome -path '*chrome-linux64*' 2>/dev/null | head -n1)"
[ -n "$CHROME_REAL" ] || die "binary Chrome tidak ditemukan di $PUPPETEER_CACHE_DIR"
ln -sfn "$(dirname "$(dirname "$CHROME_REAL")")" /opt/chrome-stable
chmod -R a+rX /opt/chrome-stable 2>/dev/null || true
ok "Chrome: /opt/chrome-stable/chrome-linux64/chrome"

# Chrome sandbox butuh unprivileged user namespaces (Ubuntu mengunci ini).
if ! sysctl -n kernel.apparmor_restrict_unprivileged_userns 2>/dev/null | grep -q '^0$'; then
  cat > /etc/sysctl.d/99-jastip-browsershot.conf <<'SYSCTL'
kernel.apparmor_restrict_unprivileged_userns = 0
SYSCTL
  sysctl --system >/dev/null 2>&1 || true
fi

# -----------------------------------------------------------------------------
say "5/8 Web server (nginx + deteksi TLS di depan)"

# Dua kemungkinan tata letak di VPS NAT:
#   A. Tidak ada proses di :80/:443 -> TLS dihentikan proxy penyedia di luar,
#      nginx cukup listen :80 (HTTP) + port NAT tambahan.
#   Caddy berjalan DI VPS -> dia pemilik :80/:443 dan sertifikatnya, jadi
#      nginx hanya listen loopback, Caddy diarahkan ke nginx.
# `|| true` wajib: grep tanpa temuan exit 1 dan set -o pipefail akan mematikan
# script tepat di VPS segar yang belum ada apa-apa di :80/:443.
WEB_PROCS="$(ss -tlnp 2>/dev/null | awk '$4 ~ /:(80|443)$/' | grep -oE '"[a-z0-9_+-]+"' | tr -d '"' | sort -u | paste -sd, - || true)"

WORLD="a"
if echo "$WEB_PROCS" | grep -q 'caddy'; then
  WORLD="b"
elif [ -n "$WEB_PROCS" ] && ! echo "$WEB_PROCS" | grep -q 'nginx'; then
  die "port 80/443 diduduki proses tak dikenal: ${WEB_PROCS}. Periksa manual sebelum melanjutkan."
fi

LISTEN_DIRECTIVES=""
if [ "$WORLD" = "b" ]; then
  LISTEN_DIRECTIVES="  listen 127.0.0.1:8080;"
else
  LISTEN_DIRECTIVES="  listen 80;"
fi
for p in ${WEB_PORTS//,/ }; do
  [ -n "$p" ] || continue
  LISTEN_DIRECTIVES="${LISTEN_DIRECTIVES}
  listen ${p};"
done

mkdir -p /etc/nginx/sites-available /etc/nginx/sites-enabled
cat > /etc/nginx/sites-available/jastip <<NGINX
server {
${LISTEN_DIRECTIVES}
  server_name ${APP_DOMAIN} _;
  root ${APP_PATH}/public;
  index index.php;
  client_max_body_size 45m;

  location / { try_files \$uri \$uri/ /index.php?\$query_string; }

  location ~ \.php\$ {
    include snippets/fastcgi-php.conf;
    fastcgi_pass unix:/run/php/php${PHP_VER}-fpm.sock;
  }

  location ~ /\.(?!well-known).* { deny all; }
}
NGINX

ln -sf /etc/nginx/sites-available/jastip /etc/nginx/sites-enabled/jastip
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl enable --now nginx >/dev/null
systemctl reload nginx
systemctl enable --now "php${PHP_VER}-fpm" >/dev/null
systemctl reload "php${PHP_VER}-fpm"
systemctl is-active --quiet nginx || die "nginx gagal start"
ok "nginx aktif (mode ${WORLD}, listen: ${LISTEN_DIRECTIVES//$'\n'/ })"

if [ "$WORLD" = "b" ]; then
  CADDY_BAK=""
  if [ -f /etc/caddy/Caddyfile ]; then
    CADDY_BAK="/etc/caddy/Caddyfile.jastip-bak-$(date +%Y%m%d%H%M%S)"
    cp -a /etc/caddy/Caddyfile "$CADDY_BAK"
  fi
  cat > /etc/caddy/Caddyfile <<CADDY
# Dikelola oleh deploy/setup-nat-vps.sh (JASTIP) — jangan edit manual.
${APP_DOMAIN} {
	reverse_proxy 127.0.0.1:8080
}
CADDY
  if command -v caddy >/dev/null 2>&1; then
    # Reload gagal (config tidak valid / service mati) -> kembalikan backup.
    # Caddy yang sedang jalan TETAP memakai config lamanya saat reload gagal,
    # jadi tidak ada outage; start hanya untuk kasus service masih mati.
    if systemctl reload caddy 2>/dev/null; then
      ok "Caddy diarahkan ke nginx (127.0.0.1:8080)"
    else
      warn "reload Caddy gagal — konfigurasi lama dikembalikan"
      if [ -n "$CADDY_BAK" ]; then
        cp -a "$CADDY_BAK" /etc/caddy/Caddyfile
      fi
      systemctl start caddy 2>/dev/null || true
    fi
  fi
fi

# -----------------------------------------------------------------------------
say "6/8 Aplikasi JASTIP (clone, .env, migrasi, seeder, admin)"

export COMPOSER_ALLOW_SUPERUSER=1

if [ -d "$APP_PATH/.git" ]; then
  echo "    repo sudah ada di $APP_PATH — kode tidak diubah (update berikutnya via GitHub Actions)"
elif [ -e "$APP_PATH" ]; then
  die "$APP_PATH sudah ada tapi bukan git repo — periksa manual"
else
  mkdir -p "$(dirname "$APP_PATH")"
  echo "    clone $REPO_URL (branch $REPO_BRANCH)..."
  git clone --branch "$REPO_BRANCH" "$REPO_URL" "$APP_PATH"
fi

if [ -f "$ENV_FILE" ]; then
  echo "    .env sudah ada — tidak ditimpa"
else
  echo "    mengunduh template .env dari GitHub..."
  curl -fsSL --connect-timeout 8 --max-time 60 \
    "https://raw.githubusercontent.com/masmbull/jastip/${REPO_BRANCH}/deploy/.env.production.example" \
    -o /tmp/jastip-env.example || die "gagal mengunduh template .env dari GitHub (raw.githubusercontent.com)"
  GLOBAL_MODULES="$(npm root -g 2>/dev/null || true)"
  NODE_MODULE_PATH=""
  if [ -n "$GLOBAL_MODULES" ] && [ -d "$GLOBAL_MODULES/puppeteer" ]; then
    NODE_MODULE_PATH="$GLOBAL_MODULES"
  fi
  sed \
    -e "s|^APP_KEY=.*|APP_KEY=|" \
    -e "s|^APP_URL=.*|APP_URL=https://${APP_DOMAIN}|" \
    -e "s|^DB_DATABASE=.*|DB_DATABASE=${DB_NAME}|" \
    -e "s|^DB_USERNAME=.*|DB_USERNAME=${DB_USER}|" \
    -e "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASS}|" \
    -e "s|^BROWSERSHOT_NODE_MODULE_PATH=.*|BROWSERSHOT_NODE_MODULE_PATH=${NODE_MODULE_PATH}|" \
    /tmp/jastip-env.example > "$ENV_FILE"
  chown root:www-data "$ENV_FILE"
  chmod 640 "$ENV_FILE"
  ok ".env produksi dibuat (APP_KEY menyusul via key:generate)"
fi

cd "$APP_PATH"
echo "    composer install --no-dev (dependensi produksi)..."
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

grep -q '^APP_KEY=base64:' "$ENV_FILE" || php artisan key:generate --force

if [ -L public/storage ]; then
  :
elif [ -e public/storage ]; then
  die "public/storage ada tapi bukan symlink — periksa manual"
else
  mkdir -p storage/app/public
  ln -s "$APP_PATH/storage/app/public" public/storage
fi

mkdir -p storage/app/public storage/framework/cache storage/framework/views \
  storage/framework/sessions storage/logs bootstrap/cache
chown -R root:www-data "$APP_PATH"
find "$APP_PATH/storage" "$APP_PATH/bootstrap/cache" -type d -exec chmod 2775 {} +
find "$APP_PATH/storage" "$APP_PATH/bootstrap/cache" -type f -exec chmod 664 {} +
sudo -u www-data test -w "$APP_PATH/storage/app/public" || die "www-data tidak bisa menulis storage/app/public"

php artisan migrate --force --no-interaction
php artisan db:seed --force --no-interaction
ok "migrasi + seeder (kategori, pengaturan, layanan) selesai"

# Akun admin: hanya dibuat kalau belum ada admin sama sekali.
ADMIN_EMAIL="admin@${APP_DOMAIN}"
ADMIN_NEW=0
ADMIN_EXISTS="$(mysql -N -e "SELECT COUNT(*) FROM \`${DB_NAME}\`.users WHERE role='admin';" 2>/dev/null || echo 0)"
if [ "${ADMIN_EXISTS:-0}" = "0" ]; then
  ADMIN_PASS="$(openssl rand -hex 12)"
  php artisan tinker --execute="App\Models\User::updateOrCreate(['email' => '${ADMIN_EMAIL}'], ['name' => 'Admin', 'username' => 'admin', 'password' => Illuminate\Support\Facades\Hash::make('${ADMIN_PASS}'), 'email_verified_at' => now(), 'role' => 'admin']);"
  printf '%s\n' "$ADMIN_PASS" > /root/jastip-admin-password.txt
  chmod 600 /root/jastip-admin-password.txt
  ADMIN_NEW=1
  ok "akun admin dibuat: ${ADMIN_EMAIL} (username: admin)"
else
  echo "    akun admin sudah ada — tidak dibuat ulang"
fi

# -----------------------------------------------------------------------------
say "7/8 SSH public key GitHub Actions"

if [ -n "$SSH_PUBKEY" ]; then
  if [ "$CI_USER" = "root" ]; then
    AUTH_KEYS="/root/.ssh/authorized_keys"
    AUTH_DIR="/root/.ssh"
    AUTH_OWNER="root:root"
  else
    AUTH_DIR="/home/${CI_USER}/.ssh"
    AUTH_KEYS="${AUTH_DIR}/authorized_keys"
    AUTH_OWNER="${CI_USER}:${CI_USER}"
  fi
  mkdir -p "$AUTH_DIR"
  chmod 700 "$AUTH_DIR"
  grep -qF "$SSH_PUBKEY" "$AUTH_KEYS" 2>/dev/null || printf '%s\n' "$SSH_PUBKEY" >> "$AUTH_KEYS"
  chmod 600 "$AUTH_KEYS"
  chown -R "$AUTH_OWNER" "$AUTH_DIR"
  FP="$(printf '%s' "$SSH_PUBKEY" | ssh-keygen -lf - 2>/dev/null || echo '?')"
  ok "pubkey terpasang di ${AUTH_KEYS} (fingerprint ${FP})"
else
  warn "tidak ada --ssh-pubkey: GitHub Actions belum bisa SSH ke VPS ini sampai key dipasang"
fi

# -----------------------------------------------------------------------------
say "8/8 Verifikasi"

cd "$APP_PATH"
RENDERER_OK=1
if sudo -u www-data php artisan invoice:check-renderer; then
  ok "renderer invoice (Chrome headless) siap"
else
  RENDERER_OK=0
  warn "renderer invoice GAGAL — PDF invoice akan jatuh ke DomPDF (layout rusak)"
  CHROME_BIN="$(find /opt/puppeteer/chrome -type f -name chrome -path '*chrome-linux64*' 2>/dev/null | head -n1)"
  if [ -n "$CHROME_BIN" ]; then
    echo "    library hilang (untuk dilaporkan):"
    ldd "$CHROME_BIN" 2>/dev/null | grep 'not found' || echo "    (ldd bersih — cek output artisan di atas)"
  fi
fi

code_of() { curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$1" 2>/dev/null || echo "000"; }

LOCAL_HOST="http://127.0.0.1"
[ "$WORLD" = "b" ] && LOCAL_HOST="http://127.0.0.1:8080"
FIRST_PORT="$(printf '%s' "$WEB_PORTS" | cut -d, -f1 | tr -d ' ')"

C_LOCAL="$(code_of "${LOCAL_HOST}/up")"
C_NAT="000"
if [ -n "$FIRST_PORT" ]; then
  C_NAT="$(code_of "http://127.0.0.1:${FIRST_PORT}/up")"
fi
C_PUBLIC="$(code_of "https://${APP_DOMAIN}/up")"
if [ "$C_PUBLIC" = "000" ]; then
  C_PUBLIC="$(curl -sk -o /dev/null -w '%{http_code}' --max-time 15 "https://${APP_DOMAIN}/up" 2>/dev/null || echo "000")"
fi

echo "    /up lokal nginx (${LOCAL_HOST}) : ${C_LOCAL}"
[ -n "$FIRST_PORT" ] && echo "    /up port NAT (127.0.0.1:${FIRST_PORT}) : ${C_NAT}"
echo "    /up https://${APP_DOMAIN} (round-trip publik) : ${C_PUBLIC}"
echo "    listener web:"
ss -tlnp 2>/dev/null | awk '$4 ~ /:(80|443|8080|'"${FIRST_PORT}"')$/{print "      "$4" -> "$NF}'

if [ "$C_LOCAL" != "200" ]; then
  warn "endpoint /up lokal bukan 200 — cek: systemctl status php${PHP_VER}-fpm nginx; tail -n 30 storage/logs/laravel.log"
fi
if [ "$C_PUBLIC" != "200" ]; then
  cat >&2 <<EOF
    HTTPS publik belum 200 (dapat ${C_PUBLIC}).
      - 502 : proxy TLS di depan (Caddy/penyedia) mengarah ke port yang tidak
              dilayani nginx. Solusi: cek panel VPS, arahkan reverse proxy ke
              port 80 VM, atau jalankan ulang script dengan
              --web-ports <port-panel>,<port-nat-lain>
      - 000 : DNS tidak menunjuk 143.20.199.50, firewall memblokir, atau NAT
              tidak hairpin (uji dari luar — dari dalam VPS kadang tidak bisa).
      - lokal 200 tapi publik 502 -> hampir pasti salah arah reverse proxy.
EOF
fi

DURATION=$(( $(date +%s) - START_TS ))
printf '\n==============================================================================\n'
printf ' JASTIP SIAP  (selesai dalam %d detik)\n' "$DURATION"
printf '==============================================================================\n'
printf ' URL      : https://%s\n' "$APP_DOMAIN"
printf ' Login    : %s  (username: admin)\n' "$ADMIN_EMAIL"
if [ "$ADMIN_NEW" = "1" ]; then
  printf ' Password : %s   <<< SIMPAN SEKARANG, hanya muncul sekali\n' "$ADMIN_PASS"
  printf '            (tersimpan juga di /root/jastip-admin-password.txt)\n'
else
  printf ' Password : (akun admin sudah ada sebelumnya)\n'
fi
printf ' Database : %s / user %s (password di %s)\n' "$DB_NAME" "$DB_USER" "$ENV_FILE"
printf ' Kode     : %s (branch %s)\n' "$APP_PATH" "$REPO_BRANCH"
# Format diawali '-' akan dibaca bash sebagai opsi printf — pakai '%s'.
printf '%s\n' '------------------------------------------------------------------------------'
printf ' Berikutnya (di mesin Windows, bukan di VPS):\n'
printf '   1. ssh-keyscan -p <SSH_PORT> <IP_VPS>  >  ...\\.ssh\\jastip_vps_known_hosts\n'
printf '   2. Set 5 secret GitHub Actions: EC2_HOST, EC2_USER, EC2_SSH_PORT,\n'
printf '      EC2_SSH_KEY, EC2_KNOWN_HOSTS\n'
printf '   3. Kabari untuk merge development -> main (deploy pertama via CI/CD)\n'
if [ "$RENDERER_OK" = "0" ]; then
  printf ' CATATAN: renderer invoice gagal — laporkan output di atas sebelum deploy.\n'
fi
printf '==============================================================================\n'
