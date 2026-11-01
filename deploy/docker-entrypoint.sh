#!/usr/bin/env bash
# 容器入口：等待数据库 → 初始化 → 启动 Apache
set -e

echo "==> 等待数据库就绪（${QM_DB_HOST:-db}:${QM_DB_PORT:-3306}）"
for i in $(seq 1 60); do
  if php -r '
      $h = getenv("QM_DB_HOST") ?: "db";
      $p = getenv("QM_DB_PORT") ?: "3306";
      $n = getenv("QM_DB_NAME") ?: "qiming";
      $u = getenv("QM_DB_USER") ?: "qiming";
      $w = getenv("QM_DB_PASS") ?: "";
      try { new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4", $u, $w); exit(0); }
      catch (Throwable $e) { exit(1); }
  ' 2>/dev/null; then
    echo "    数据库已就绪"
    break
  fi
  if [ "$i" = "60" ]; then
    echo "    数据库等待超时" >&2
    exit 1
  fi
  sleep 2
done

cd /var/www/html

if [ ! -f storage/.installed ]; then
  echo "==> 建表并导入种子数据"
  php bin/install.php
  if [ "${QM_RUN_SEO:-1}" = "1" ]; then
    echo "==> 生成 SEO 名字页"
    php bin/gen_seo.php "${QM_SEO_PER_SURNAME:-10}"
  fi
  touch storage/.installed
else
  echo "==> 已完成初始化，跳过"
fi

chown -R www-data:www-data storage 2>/dev/null || true

echo "==> 启动 Apache"
exec "$@"
