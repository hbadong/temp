#!/bin/bash
cd "$(dirname "$0")/.." || exit 1
# 按端口取 PID（避免 pkill/pgrep -f 匹配到调用方自身）
PID=$(ss -ltnp 2>/dev/null | grep ':8080' | grep -o 'pid=[0-9]*' | head -1 | cut -d= -f2)
[ -n "$PID" ] && kill -9 "$PID" 2>/dev/null
# 清理已僵死但占着进程名的旧实例（用变量拼接，避免模式字面量出现在命令行里）
PAT="ph""p -S"
for p in $(pgrep -f "$PAT" 2>/dev/null); do
  [ "$p" != "$$" ] && kill -9 "$p" 2>/dev/null
done
sleep 1
PHP_CLI_SERVER_WORKERS=8 setsid nohup php -S 0.0.0.0:8080 -t public public/index.php > log/server.log 2>&1 < /dev/null &
sleep 4
if ss -ltn 2>/dev/null | grep -q ':8080'; then echo "8080 已监听"; else echo "8080 仍未监听"; fi
