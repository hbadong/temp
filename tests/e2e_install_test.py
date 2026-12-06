#!/usr/bin/env python3
"""安装向导端到端测试：走完四步，验证锁文件与页面状态。"""
import http.cookiejar
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get("QM_BASE", "http://127.0.0.1:8080")
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
LOCK = os.path.join(ROOT, "storage", "install.lock")
TESTDB = os.path.join(ROOT, "storage", "e2e_install.sqlite")

cj = http.cookiejar.CookieJar()
op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))

fails = []


def check(name, cond, extra=""):
    print(("  [OK] " if cond else "  [FAIL] ") + name + (f"  {extra}" if extra and not cond else ""))
    if not cond:
        fails.append(name)


def get(path):
    with op.open(BASE + path) as r:
        return r.status, r.read().decode("utf-8", "replace")


def post(path, data):
    body = urllib.parse.urlencode(data).encode()
    req = urllib.request.Request(BASE + path, data=body, method="POST")
    with op.open(req) as r:
        return r.status, r.read().decode("utf-8", "replace"), r.geturl()


def csrf(html):
    m = re.search(r'name="_csrf" value="([^"]+)"', html)
    return m.group(1) if m else ""


# 清理上一轮残留，保证从「未安装」状态开始
for f in (LOCK, TESTDB):
    if os.path.exists(f):
        os.remove(f)

print("1) 环境检查页")
st, html = get("/install/")
check("HTTP 200", st == 200)
check("显示环境检查", "环境检查" in html)
check("可进入下一步", "下一步：配置数据库" in html)

print("2) 数据库配置页")
st, html = get("/install/database")
check("HTTP 200", st == 200)
check("含 CSRF 令牌", csrf(html) != "")
token = csrf(html)

print("3) 提交数据库配置（SQLite）")
st, html, url = post("/install/database", {
    "_csrf": token, "driver": "sqlite", "sqlite": "storage/e2e_install.sqlite",
    "host": "127.0.0.1", "port": "3306", "database": "qiming", "username": "qiming",
    "base_url": "",
})
check("跳到管理员设置", "设置管理员账号" in html, url)
check("显示导入结果", "字库" in html)
m = re.search(r"字库：<b>(\d+)</b>", html)
chars = int(m.group(1)) if m else 0
check("导入字库数量 > 0", chars > 0, f"chars={chars}")
check("测试库已创建", os.path.exists(TESTDB))
token = csrf(html)

print("4) 提交管理员账号")
st, html, url = post("/install/admin", {
    "_csrf": token, "username": "e2eadmin", "password": "e2ePass123", "password2": "e2ePass123",
})
check("跳到完成页", "安装完成" in html, url)
check("锁文件已写入", os.path.exists(LOCK))

print("5) 重复访问应被拒绝")
st, html = get("/install/")
check("提示已安装", "系统已安装" in html)

print("6) 用新账号登录后台")
st, html = get("/admin/login")
token = csrf(html)
st, html, url = post("/admin/login", {"_csrf": token, "username": "e2eadmin", "password": "e2ePass123"})
check("登录成功进入仪表盘", "仪表盘" in html, url)

print("7) 后台新页面")
st, html = get("/admin/profile/")
check("账号设置页可用", st == 200 and "账号设置" in html)
st, html = get("/admin/system/")
check("系统与升级页可用", st == 200 and "系统与升级" in html)
check("显示当前版本", "当前 v" in html)
check("含侧边栏导航", "admin-nav" in html)

print()
if fails:
    print(f"失败 {len(fails)} 项: " + "; ".join(fails))
    sys.exit(1)
print("全部通过")
