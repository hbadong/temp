#!/usr/bin/env bash
# ============================================================
# 起名网站系统 · Ubuntu / Debian 一键部署脚本
#
# 用法（root 执行）：
#   bash deploy/install-ubuntu.sh
#
# 可用环境变量覆盖默认值：
#   APP_DIR=/var/www/qiming     部署目录
#   SITE_DOMAIN=_               域名（_ 表示默认站点）
#   DB_NAME=qiming DB_USER=qiming DB_PASS=<随机生成>
#   ADMIN_PASS=<随机生成>       后台初始密码
#   SKIP_APT=1                  跳过软件包安装（已装好环境时）
#   SKIP_SERVICE=1              跳过服务启停（容器/无 systemd 环境）
#   RUN_SEO=1                   生成 SEO 名字页
# ============================================================
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/qiming}"
SITE_DOMAIN="${SITE_DOMAIN:-_}"
DB_NAME="${DB_NAME:-qiming}"
DB_USER="${DB_USER:-qiming}"
DB_PASS="${DB_PASS:-$(head -c 18 /dev/urandom | base64 | tr -d '/+=' | head -c 20)}"
ADMIN_PASS="${ADMIN_PASS:-$(head -c 18 /dev/urandom | base64 | tr -d '/+=' | head -c 16)}"
SKIP_APT="${SKIP_APT:-0}"
SKIP_SERVICE="${SKIP_SERVICE:-0}"
RUN_SEO="${RUN_SEO:-1}"

SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

log()  { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m[!] %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31m[x] %s\033[0m\n' "$*" >&2; exit 1; }

[ "$(id -u)" = "0" ] || die "请用 root 执行（sudo bash deploy/install-ubuntu.sh）"

# ---------- 1. 软件包 ----------
if [ "$SKIP_APT" != "1" ]; then
  log "安装 Nginx / PHP / MySQL"
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq

  PHP_PKG="php-fpm"
  for v in 8.4 8.3 8.2 8.1; do
    if apt-cache policy "php${v}-fpm" 2>/dev/null | grep -q 'Candidate: [0-9]'; then
      PHP_PKG="php${v}-fpm"; PHP_VER="$v"; break
    fi
  done
  [ -n "${PHP_VER:-}" ] || die "未找到可用的 php-fpm 包，请先添加 PHP 源"

  # MySQL 或 MariaDB 二选一
  DB_PKG="mysql-server"
  apt-cache policy mysql-server 2>/dev/null | grep -q 'Candidate: [0-9]' || DB_PKG="mariadb-server"

  apt-get install -y -qq nginx "$PHP_PKG" \
    "php${PHP_VER}-mysql" "php${PHP_VER}-mbstring" "php${PHP_VER}-cli" "$DB_PKG"
  PHP_SOCK="/run/php/php${PHP_VER}-fpm.sock"
else
  PHP_VER=""
  for v in 8.4 8.3 8.2 8.1; do
    [ -S "/run/php/php${v}-fpm.sock" ] && { PHP_VER="$v"; break; }
  done
  [ -n "$PHP_VER" ] || die "未找到运行中的 php-fpm，且已指定 SKIP_APT=1"
  PHP_SOCK="/run/php/php${PHP_VER}-fpm.sock"
fi
log "PHP 版本：${PHP_VER}，socket：${PHP_SOCK}"

# ---------- 2. 部署代码 ----------
log "部署代码到 ${APP_DIR}"
mkdir -p "$(dirname "$APP_DIR")"
if [ "$SRC_DIR" != "$APP_DIR" ]; then
  rm -rf "$APP_DIR"
  cp -r "$SRC_DIR" "$APP_DIR"
fi
mkdir -p "$APP_DIR/storage"
chown -R www-data:www-data "$APP_DIR"
chmod -R 755 "$APP_DIR"
chmod -R 775 "$APP_DIR/storage"

# ---------- 3. 数据库 ----------
log "创建数据库与账号"
DB_CLIENT="mysql"
command -v mysql >/dev/null 2>&1 || DB_CLIENT="mariadb"
$DB_CLIENT -uroot <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

# ---------- 4. 写入配置 ----------
log "生成 .env"
cat > "$APP_DIR/.env" <<ENVEOF
QM_DB_DRIVER=mysql
QM_DB_HOST=127.0.0.1
QM_DB_PORT=3306
QM_DB_NAME=${DB_NAME}
QM_DB_USER=${DB_USER}
QM_DB_PASS=${DB_PASS}

QM_BASE_URL=
QM_DEBUG=0
QM_PAY_MODE=mock
QM_PAY_SIGN_KEY=$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')
ENVEOF
chmod 640 "$APP_DIR/.env"
chown www-data:www-data "$APP_DIR/.env"

# ---------- 5. 建表与导入数据 ----------
log "建表并导入数据"
cd "$APP_DIR"
php bin/install.php
if [ "$RUN_SEO" = "1" ]; then
  log "生成 SEO 名字页"
  php bin/gen_seo.php 10
fi

# 设置后台密码
php -r '
require "app/bootstrap.php";
$h = password_hash($argv[1], PASSWORD_DEFAULT);
Db::update("qm_admin", ["password_hash" => $h], "username = ?", ["admin"]);
echo "后台密码已设置\n";
' "$ADMIN_PASS"
chown -R www-data:www-data "$APP_DIR"

# ---------- 6. Nginx 配置 ----------
log "写入 Nginx 站点配置"
NGINX_CONF="/etc/nginx/sites-available/qiming"
cat > "$NGINX_CONF" <<NGINXEOF
server {
    listen 80;
    listen [::]:80;
    server_name ${SITE_DOMAIN};
    root ${APP_DIR}/public;
    index index.php;

    charset utf-8;
    client_max_body_size 4m;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location /assets/ {
        expires 30d;
        add_header Cache-Control "public";
    }

    location ~* \.(env|sql|md|log)$ { deny all; }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${PHP_SOCK};
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
    }
}
NGINXEOF

if [ "$SITE_DOMAIN" = "_" ]; then
  rm -f /etc/nginx/sites-enabled/default
fi
ln -sf "$NGINX_CONF" /etc/nginx/sites-enabled/qiming
nginx -t || die "Nginx 配置校验失败"

# ---------- 7. 启动服务 ----------
if [ "$SKIP_SERVICE" != "1" ]; then
  log "启动服务"
  systemctl enable --now "php${PHP_VER}-fpm" >/dev/null 2>&1 || true
  systemctl enable --now nginx >/dev/null 2>&1 || true
  systemctl enable --now mysql >/dev/null 2>&1 || systemctl enable --now mariadb >/dev/null 2>&1 || true
  systemctl reload nginx >/dev/null 2>&1 || nginx -s reload
fi

# ---------- 8. 自检 ----------
log "部署自检"
CODE=$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1/ || echo 000)
if [ "$CODE" = "200" ]; then
  echo "  首页访问正常（HTTP 200）"
else
  warn "首页返回 HTTP ${CODE}，请检查 nginx 与 php-fpm 状态"
fi

if [ "$SITE_DOMAIN" = "_" ]; then
  SHOW_HOST="<服务器IP或域名>"
else
  SHOW_HOST="$SITE_DOMAIN"
fi

cat <<EOF

============================================================
部署完成
------------------------------------------------------------
站点目录    ${APP_DIR}
站点地址    http://${SHOW_HOST}/
后台地址    http://${SHOW_HOST}/admin/login
后台账号    admin
后台密码    ${ADMIN_PASS}
数据库      ${DB_NAME} / ${DB_USER}
数据库密码  ${DB_PASS}
------------------------------------------------------------
请立即记录以上密码，并完成：
  1. 修改后台密码（写入 qm_admin.password_hash）
  2. 接入真实支付后删除 /pay/mock 路由
  3. 页脚替换 ICP 备案号
  4. 配置 HTTPS（certbot --nginx -d 你的域名）
============================================================
EOF
