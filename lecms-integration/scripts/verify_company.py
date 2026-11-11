#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
公司起名扩展 · 专项回归验证

覆盖：表单生成 / 报告卡六类信息 / 核验入口 / 独立查重页 / 参数页 TDK /
      sharecode 继承 / 爬虫预渲染 / 移动端 / JS 错误 / 截图
"""
import asyncio
import os
import sys
from playwright.async_api import async_playwright

BASE = "http://127.0.0.1:8090/view/haoiming/tool"
SHOT = "/workspace/lecms-integration/seo_fixes"
PASS, FAIL = [], []


def check(name, cond, detail=""):
    (PASS if cond else FAIL).append(name)
    print(("  OK  " if cond else "  FAIL ") + name + ((" | " + str(detail)) if detail else ""))


async def main():
    async with async_playwright() as p:
        browser = await p.chromium.launch()
        errs = []

        # ---------- 1. 公司起名页 ----------
        page = await browser.new_page(viewport={"width": 1280, "height": 900})
        page.on("pageerror", lambda e: errs.append("gongsi: " + str(e)))
        await page.goto(BASE + "/gongsi.html", wait_until="networkidle")
        await page.wait_for_timeout(500)
        n_ind = await page.locator("#cp-industry option").count()
        check("行业下拉扩展到 14 类", n_ind == 14, f"{n_ind} 项")
        check("新增表单控件齐全", all([
            await page.locator("#cp-form").count(),
            await page.locator("#cp-avoid").count(),
            await page.locator('input[name="cp-len"]').count() == 2,
        ]))
        check("页面静态指南含核名规则", "行政区划 + 字号 + 行业 + 组织形式" in await page.content())

        await page.select_option("#cp-industry", "tech")
        await page.fill("#cp-city", "杭州")
        await page.check('input[name="cp-len"][value="3"]')
        await page.check("#cp-avoid")
        await page.click('#form-company button[type="submit"]')
        await page.wait_for_selector("#company-result .cp-card", timeout=10000)
        cards = await page.locator("#company-result .cp-card").count()
        check("生成 9 张报告卡", cards == 9, f"{cards} 张")

        first = page.locator("#company-result .cp-card").first
        name = (await first.locator(".name-text").inner_text()).strip()
        check("名称含行政区划/行业/组织形式", ("杭州" in name and len(name) > 8), name)
        vbtns = await first.locator(".cp-vbtn").count()
        check("核验入口 6 个", vbtns == 6, f"{vbtns} 个")
        hrefs = await first.locator(".cp-vbtn").evaluate_all("els => els.map(e => e.href)")
        check("核验链接为外站且带查询词", all(h.startswith("http") for h in hrefs), hrefs[1][:70] if len(hrefs) > 1 else "")
        check("重名风险标签存在", await first.locator(".cp-tags .dup-hi, .cp-tags .dup-mid, .cp-tags .dup-lo").count() > 0)

        await first.locator(".cp-details summary").click()
        body = await first.inner_text()
        for label, kw in [("字号逐字详解", "字义 / 寓意"), ("六维评分", "重名安全"),
                          ("工商核名", "名称结构"), ("商标域名", "商标与域名核查清单"),
                          ("避让建议", "备选低饱和字号")]:
            check("报告卡含「" + label + "」", kw in body, kw)
        check("逐字详解表格有 3 行（三字字号）", await first.locator(".cp-table tbody tr").count() >= 3)
        await page.screenshot(path=SHOT + "/company_gongsi_card.png", full_page=False)

        # 已知企业字号避让（用户反馈：极睿）
        head = await page.locator("#company-result .cp-head").inner_text()
        check("结果区标明已避让清单规模", "已避让" in head and "极睿" in head, head[:60].replace("\n", " "))
        allnames = await page.locator("#company-result .name-text").all_inner_texts()
        blocked = ["极睿", "华为", "极智", "云图", "华盛", "鼎盛"]
        check("生成结果不含已知/高饱和字号",
              not any(b in "".join(allnames) for b in blocked), "".join(allnames)[:60])

        # 备选字号按钮：点击应跳到查重页且带 c 参数
        await first.locator(".cp-alt").first.click()
        await page.wait_for_load_state("domcontentloaded")
        check("备选字号跳转查重页", "qiyechongming.html" in page.url and "c=" in page.url, page.url.split("/")[-1][:60])

        # ---------- 2. 独立企业重名查询页 ----------
        pc = await browser.new_page(viewport={"width": 1280, "height": 900})
        pc.on("pageerror", lambda e: errs.append("qiyechongming: " + str(e)))
        await pc.goto(BASE + "/qiyechongming.html?c=%E5%8D%8E%E7%9B%9B", wait_until="networkidle")
        await pc.wait_for_selector("#cpcheck-result .cp-check", timeout=10000)
        txt = await pc.locator("#cpcheck-result").inner_text()
        check("查重页渲染结果", "企业重名风险估算" in txt)
        check("高频字号识别为高风险", "高" in await pc.locator(".cp-riskbig").inner_text())
        check("结构解析表存在", await pc.locator("#cpcheck-result .cp-table").count() >= 1)
        check("查重页核验入口 6 个", await pc.locator("#cpcheck-result .cp-vbtn").count() == 6)
        check("参数页 TDK 差异化", "华盛" in await pc.title(), await pc.title())
        check("口径声明显著", "非工商注册数据" in txt)
        await pc.screenshot(path=SHOT + "/company_qiyechongming.png", full_page=False)

        # 完整名称解析
        await pc.goto(BASE + "/qiyechongming.html?c=%E6%9D%AD%E5%B7%9E%E4%BA%91%E7%A6%BE%E7%A7%91%E6%8A%80%E6%9C%89%E9%99%90%E8%B4%A3%E4%BB%BB%E5%85%AC%E5%8F%B8", wait_until="networkidle")
        await pc.wait_for_selector("#cpcheck-result .cp-check", timeout=10000)
        t2 = await pc.locator("#cpcheck-result").inner_text()
        check("完整名称解析出行政区划/行业/组织形式",
              all(k in t2 for k in ["杭州", "科技", "有限责任公司"]), t2[:80].replace("\n", " "))

        # ---------- 2b. 已知企业字号避让：确定性命中 ----------
        pk = await browser.new_page(viewport={"width": 1280, "height": 900})
        pk.on("pageerror", lambda e: errs.append("known: " + str(e)))
        await pk.goto(BASE + "/qiyechongming.html?c=%E6%9E%81%E7%9D%BF", wait_until="networkidle")
        await pk.wait_for_selector("#cpcheck-result .cp-check", timeout=10000)
        ktxt = await pk.locator("#cpcheck-result").inner_text()
        kwarn = await pk.locator("#cpcheck-result .cp-known-warn").count()
        check("极睿命中已知企业字号警示块", kwarn == 1, f"{kwarn} 个")
        check("警示标明来源为用户反馈", "用户反馈的已存在字号" in ktxt)
        check("极睿判为高风险且 ≥90 分",
              "92" in ktxt and "高" in await pk.locator(".cp-riskbig").inner_text())
        check("明确声明非工商全量库", "不是工商登记全量库" in ktxt)
        desc = await pk.locator('meta[name="description"]').get_attribute("content")
        check("参数页 description 改为避让口径",
              "已命中已知企业字号避让清单" in (desc or ""), (desc or "")[:60])
        check("确定性命中仍保留 6 个核验入口",
              await pk.locator("#cpcheck-result .cp-vbtn").count() == 6)
        await pk.screenshot(path=SHOT + "/company_known_jirui.png", full_page=False)

        await pk.goto(BASE + "/qiyechongming.html?c=%E5%8D%8E%E4%B8%BA", wait_until="networkidle")
        await pk.wait_for_selector("#cpcheck-result .cp-check", timeout=10000)
        check("公开知名企业字号同样命中",
              "公开知名的企业/品牌字号" in await pk.locator("#cpcheck-result").inner_text())
        await pk.goto(BASE + "/qiyechongming.html?c=%E7%A0%9A%E6%BE%84%E6%B2%90", wait_until="networkidle")
        await pk.wait_for_selector("#cpcheck-result .cp-check", timeout=10000)
        check("冷门三字字号不误报命中",
              await pk.locator("#cpcheck-result .cp-known-warn").count() == 0)

        # ---------- 3. sharecode 继承 ----------
        ps = await browser.new_page()
        await ps.goto(BASE + "/gongsi.html?sharecode=TEST123", wait_until="networkidle")
        await ps.wait_for_timeout(600)
        links = await ps.locator("a[href]").evaluate_all(
            "els => els.map(e => e.getAttribute('href')).filter(h => h && !h.startsWith('http') && !h.startsWith('#'))")
        inherited = [h for h in links if "sharecode=" in h]
        check("站内链接继承 sharecode", len(inherited) > 0 and len(inherited) == len(links),
              f"{len(inherited)}/{len(links)} 个相对链接已带参数")

        # ---------- 4. 移动端 ----------
        pm = await browser.new_page(viewport={"width": 375, "height": 812}, is_mobile=True)
        await pm.goto(BASE + "/gongsi.html", wait_until="networkidle")
        await pm.click('#form-company button[type="submit"]')
        await pm.wait_for_selector("#company-result .cp-card", timeout=10000)
        ov = await pm.evaluate("() => document.documentElement.scrollWidth - document.documentElement.clientWidth")
        check("移动端零横向溢出", ov <= 1, f"溢出 {ov}px")
        await pm.screenshot(path=SHOT + "/company_gongsi_mobile.png", full_page=False)

        # ---------- 5. 爬虫 UA 预渲染管线 ----------
        pb = await browser.new_page(user_agent="Mozilla/5.0 (compatible; Baiduspider/2.0)")
        resp = await pb.goto(BASE + "/qiyechongming.html?c=%E6%9E%81%E7%9D%BF",
                             wait_until="domcontentloaded", timeout=30000)
        ph = await resp.text()
        check("爬虫 UA 返回 200", resp.status == 200, resp.status)
        check("爬虫可见已知字号警示", "已命中已知企业字号" in ph or "cp-known-warn" in ph)

        check("JS 运行时错误 0", len(errs) == 0, errs[:2])
        await browser.close()

    print("\n===== 汇总：通过 %d / 失败 %d =====" % (len(PASS), len(FAIL)))
    if FAIL:
        print("失败项：" + "、".join(FAIL))
        sys.exit(1)


if __name__ == "__main__":
    os.makedirs(SHOT, exist_ok=True)
    asyncio.run(main())
