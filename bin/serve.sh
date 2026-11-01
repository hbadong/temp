#!/usr/bin/env bash
# 本地开发服务器：bin/serve.sh [端口]
PORT="${1:-8080}"
cd "$(dirname "$0")/.." || exit 1
for pid in $(pgrep -f "[p]hp -S 127.0.0.1:${PORT}" 2>/dev/null); do kill "$pid" 2>/dev/null; done
sleep 1
setsid php -S "127.0.0.1:${PORT}" -t public public/index.php > storage/server.log 2>&1 < /dev/null &
sleep 2
code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:${PORT}/")
echo "server started on http://127.0.0.1:${PORT} (HTTP ${code})"
