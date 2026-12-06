#!/bin/bash
# 启动本地数据库（MySQL 或 MariaDB，沙箱/开发用），并保证 qiming 库与账号存在。
# 两个服务端的可执行文件名不同（mysqld / mariadbd），这里都认。
set -e
mkdir -p /run/mysqld && chown -R mysql:mysql /run/mysqld /var/lib/mysql 2>/dev/null || true

if command -v mariadbd >/dev/null 2>&1; then
  SRV=mariadbd
elif command -v mysqld >/dev/null 2>&1; then
  SRV=mysqld
else
  echo "未找到 mysqld / mariadbd，请先安装 mysql-server 或 mariadb-server" >&2
  exit 1
fi

# --skip-name-resolve：省掉每次连接的反向 DNS 解析（两个服务端都支持；
# PHP 每个请求都会新建一次连接，这一项对首字节时间有实际影响）
ARGS=(--user=mysql --bind-address=127.0.0.1 --port=3306 --socket=/run/mysqld/mysqld.sock --skip-name-resolve)
# MySQL 8 默认还起一个 X Protocol 端口，本项目用不到；MariaDB 没有这个参数
[ "$SRV" = "mysqld" ] && ARGS+=(--mysqlx=OFF)

if ! mysqladmin ping --silent 2>/dev/null; then
  setsid nohup "$SRV" "${ARGS[@]}" > log/mysqld.log 2>&1 < /dev/null &
  for i in $(seq 1 60); do
    mysqladmin ping --silent 2>/dev/null && break
    sleep 1
  done
fi
mysqladmin ping 2>/dev/null || { echo "数据库启动失败"; tail -20 log/mysqld.log; exit 1; }

mysql -uroot <<'SQL' 2>/dev/null || true
CREATE DATABASE IF NOT EXISTS qiming DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'qiming'@'%' IDENTIFIED BY 'qiming';
CREATE USER IF NOT EXISTS 'qiming'@'localhost' IDENTIFIED BY 'qiming';
GRANT ALL PRIVILEGES ON qiming.* TO 'qiming'@'%';
GRANT ALL PRIVILEGES ON qiming.* TO 'qiming'@'localhost';
FLUSH PRIVILEGES;
SQL
echo "数据库就绪（${SRV}）：$(mysql -N -B -e 'SELECT VERSION()')"
