#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
公司起名扩展 · 站点配套补丁（可重复执行）

  1. inc-header.htm / inc-footer.htm 导航加入「企业重名查询」
  2. main.7.js 四处工具清单 / 关键词表加入新页
  3. gen_sitemap.py tools 清单加入新页
  4. router.php：pageType 判定、NO_PARAM_PAGES、canonical 参数保留列表
  5. prender.py：DETAIL_SELECTORS 加入新页
"""
import sys

ROOT = "/var/www/lecms"
VIEW = ROOT + "/view/haoiming"
SCRIPTS = "/workspace/lecms-integration/scripts"

NEW_LINK = '<a href="{$cfg[tpl]}tool/qiyechongming.html">企业重名查询</a>'
OLD_LINK = '<a href="{$cfg[tpl]}tool/gongsi.html">公司起名</a>'


def patch(path, pairs, label):
    s = open(path, encoding="utf-8").read()
    changed = 0
    for old, new in pairs:
        if new in s and old not in s:
            continue                      # 已打过补丁
        if old not in s:
            print("WARN 未命中 %s: %r" % (label, old[:60]), file=sys.stderr)
            continue
        s = s.replace(old, new, 1)
        changed += 1
    open(path, "w", encoding="utf-8").write(s)
    print("  %-46s 命中 %d 处" % (label, changed))
    return changed


def main():
    print("== 导航 ==")
    patch(VIEW + "/inc-header.htm", [(OLD_LINK, OLD_LINK + NEW_LINK)], "inc-header.htm 顶部导航")
    # 第二处（移动端抽屉）用同一替换的第二次命中
    s = open(VIEW + "/inc-header.htm", encoding="utf-8").read()
    if s.count(OLD_LINK + NEW_LINK) == 1 and OLD_LINK in s:
        s = s.replace(OLD_LINK, OLD_LINK + NEW_LINK, 1)
        open(VIEW + "/inc-header.htm", "w", encoding="utf-8").write(s)
        print("  inc-header.htm 第二处导航已补")
    patch(VIEW + "/inc-footer.htm", [(OLD_LINK, OLD_LINK + NEW_LINK)], "inc-footer.htm")

    print("== main.7.js 工具清单 ==")
    patch(VIEW + "/js/main.7.js", [
        ('["店铺起名", "gongsi.html"],',
         '["店铺起名", "gongsi.html"], ["企业重名查询", "qiyechongming.html"], ["公司名称查重", "qiyechongming.html"],'),
        ('["gongsi.html", "公司起名"],\n',
         '["gongsi.html", "公司起名"], ["qiyechongming.html", "企业重名查询"],\n'),
        ('<a href="${toolUrl("gongsi.html")}">公司起名</a>',
         '<a href="${toolUrl("gongsi.html")}">公司起名</a><a href="${toolUrl("qiyechongming.html")}">企业重名查询</a>'),
        ('["gongsi.html", "公司起名"]]',
         '["gongsi.html", "公司起名"], ["qiyechongming.html", "企业重名查询"]]'),
    ], "main.7.js")

    print("== sitemap 生成器 ==")
    patch(SCRIPTS + "/gen_sitemap.py", [
        ('"surname", "char", "mingzi", "search", "faq", "lib"]',
         '"surname", "char", "mingzi", "search", "faq", "lib", "qiyechongming"]'),
    ], "gen_sitemap.py tools")

    print("== router.php 预渲染白名单 ==")
    patch(ROOT + "/prerender/router.php", [
        ("elseif (preg_match('#/tool/lib\\.html$#i', $path))       $pageType = 'lib';",
         "elseif (preg_match('#/tool/lib\\.html$#i', $path))       $pageType = 'lib';\n"
         "elseif (preg_match('#/tool/qiyechongming\\.html$#i', $path)) $pageType = 'qiyechongming';"),
        ("$NO_PARAM_PAGES = ['faq', 'shengxiao', 'poems', 'baijiaxing', 'lib'];",
         "$NO_PARAM_PAGES = ['faq', 'shengxiao', 'poems', 'baijiaxing', 'lib', 'qiyechongming'];"),
        ("in_array($pageType, ['char', 'surname', 'mingzi', 'shengxiao'], true)",
         "in_array($pageType, ['char', 'surname', 'mingzi', 'shengxiao', 'qiyechongming'], true)"),
    ], "router.php")

    print("== prender.py 选择器 ==")
    patch(ROOT + "/prerender/prender.py", [
        ('    "lib.html": "#lib-grid",',
         '    "lib.html": "#lib-grid",\n    "qiyechongming.html": "#cpcheck-result",'),
    ], "prender.py DETAIL_SELECTORS")


if __name__ == "__main__":
    main()
