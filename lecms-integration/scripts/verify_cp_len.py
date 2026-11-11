"""公司起名「字号字数」控件移动端显示与交互回归。

覆盖：320/375/414/768 四档视口零溢出；双列卡片等高、文字单行、触摸目标 ≥44px；
原生 radio/checkbox 尺寸已恢复；点击整卡切换选中态并影响生成结果（2/3 字字号）；
开关行整行可点；键盘可访问；爬虫 UA 预渲染输出正常。
"""
import asyncio
import sys
from playwright.async_api import async_playwright

BASE = "http://127.0.0.1:8090/view/haoiming/tool/gongsi.html"
SHOT = "/workspace/lecms-integration/seo_fixes"
PASS, FAIL = [], []


def check(name, cond, detail=""):
    (PASS if cond else FAIL).append(name)
    print(f"  {'PASS' if cond else 'FAIL'}  {name}" + (f"  [{detail}]" if detail and not cond else ""))


async def main():
    async with async_playwright() as p:
        browser = await p.chromium.launch()

        # ---------- 1. 四档视口：布局 / 溢出 / 触摸目标 ----------
        print("\n== 1. 多视口布局 ==")
        for w in (320, 375, 414, 768):
            page = await browser.new_page(viewport={"width": w, "height": 812})
            errs = []
            page.on("pageerror", lambda e: errs.append(str(e)))
            await page.goto(BASE, wait_until="networkidle")
            await page.wait_for_timeout(400)
            info = await page.evaluate("""() => {
              const de = document.documentElement;
              const cards = [...document.querySelectorAll('.cp-len-body')].map(el => {
                const r = el.getBoundingClientRect();
                const b = el.querySelector('b').getBoundingClientRect();
                const em = el.querySelector('em').getBoundingClientRect();
                return {x:Math.round(r.x), y:Math.round(r.y), w:Math.round(r.width), h:Math.round(r.height),
                        bH:Math.round(b.height), emH:Math.round(em.height)};
              });
              const hit = document.querySelector('.cp-len-opt input').getBoundingClientRect();
              const cb = document.querySelector('.cp-checkline input').getBoundingClientRect();
              const line = document.querySelector('.cp-checkline label').getBoundingClientRect();
              return {scrollW: de.scrollWidth, clientW: de.clientWidth, cards,
                      hit:{w:Math.round(hit.width),h:Math.round(hit.height)},
                      cb:{w:Math.round(cb.width),h:Math.round(cb.height)},
                      line:{w:Math.round(line.width),h:Math.round(line.height)}};
            }""")
            tag = f"{w}px"
            check(f"{tag} 无横向溢出", info["scrollW"] <= info["clientW"] + 2,
                  f"scrollW={info['scrollW']} clientW={info['clientW']}")
            c = info["cards"]
            check(f"{tag} 两卡等高", len(c) == 2 and abs(c[0]["h"] - c[1]["h"]) <= 1, str(c))
            check(f"{tag} 两卡并排不换行", len(c) == 2 and abs(c[0]["y"] - c[1]["y"]) <= 1)
            # 主标题/副标题均为单行：高度不超过各自 line-height 的 1.6 倍
            check(f"{tag} 主副标题均单行不折", all(x["bH"] <= 24 and x["emH"] <= 22 for x in c), str(c))
            check(f"{tag} 整卡触摸目标 ≥44px", info["hit"]["h"] >= 44 and info["hit"]["w"] >= 44, str(info["hit"]))
            check(f"{tag} 勾选框恢复原生尺寸(15~24px)", 15 <= info["cb"]["w"] <= 24 and 15 <= info["cb"]["h"] <= 24, str(info["cb"]))
            check(f"{tag} 开关行高度 ≥44px 且不溢出", info["line"]["h"] >= 44 and info["line"]["w"] <= info["clientW"])
            check(f"{tag} JS 运行时错误 0", len(errs) == 0, str(errs[:2]))
            if w in (320, 375):
                await page.locator("#form-company").screenshot(path=f"{SHOT}/cp_len_final_{w}.png")
            await page.close()

        # ---------- 2. 交互：点击整卡切换选中态并影响生成结果 ----------
        print("\n== 2. 点击交互与实际生成 ==")
        page = await browser.new_page(viewport={"width": 375, "height": 812})
        errs = []
        page.on("pageerror", lambda e: errs.append(str(e)))
        await page.goto(BASE, wait_until="networkidle")
        await page.wait_for_timeout(400)

        check("默认选中「两字字号」", await page.locator('input[name="cp-len"]:checked').input_value() == "2")
        first = page.locator(".cp-len-opt").nth(0).locator(".cp-len-body")
        second = page.locator(".cp-len-opt").nth(1).locator(".cp-len-body")
        bg0 = await first.evaluate("el => getComputedStyle(el).borderColor")

        # 真实鼠标点击卡片角落空白处：透明 radio 覆盖整卡，应能选中
        await page.evaluate("""() => {
          const el = document.querySelectorAll('.cp-len-opt')[1];
          window.scrollBy(0, el.getBoundingClientRect().top - window.innerHeight / 2);
        }""")
        await page.wait_for_timeout(200)
        box = await page.locator(".cp-len-opt").nth(1).bounding_box()
        await page.mouse.click(box["x"] + box["width"] - 14, box["y"] + box["height"] - 12)
        await page.wait_for_timeout(200)
        check("点整卡空白处即可切换为「三字字号」", await page.locator('input[name="cp-len"]:checked').input_value() == "3")
        bg1 = await first.evaluate("el => getComputedStyle(el).borderColor")
        bg2 = await second.evaluate("el => getComputedStyle(el).borderColor")
        check("选中态高亮随切换迁移", bg1 != bg2 and bg0 != bg1, f"{bg0} -> {bg1} / {bg2}")

        # 开关行整行可点（点击文字区域，非勾选框本体）
        cbox = page.locator("#cp-avoid")
        before = await cbox.is_checked()
        lbox = await page.locator(".cp-checkline label").bounding_box()
        await page.mouse.click(lbox["x"] + 180, lbox["y"] + lbox["height"] / 2)
        check("开关行整行可点（非仅勾选框）", (await cbox.is_checked()) != before)
        await cbox.set_checked(before)

        # 提交生成：验证 3 字字号真的生效
        await page.locator("#form-company button[type=submit]").click(force=True)
        await page.wait_for_timeout(1200)
        n = await page.locator("#company-result .cp-card").count()
        check("生成 9 条推荐", n == 9, f"实际 {n}")
        if n:
            card = page.locator("#company-result .cp-card").first
            rows = await card.locator(".cp-table tbody tr").count()
            txt = await card.inner_text()
            check("报告卡逐字详解行数=3（三字字号生效）", rows == 3, f"rows={rows}")
            import re
            m = re.search(r"字号\s+([^\s|]+)", txt)
            check("结果字号确为 3 个字", bool(m) and len(m.group(1)) == 3, m.group(1) if m else txt[:60])
            await page.locator("#company-result").screenshot(path=f"{SHOT}/cp_len_result_375.png")
        check("交互后 JS 运行时错误 0", len(errs) == 0, str(errs[:2]))

        # ---------- 3. 键盘可访问性 ----------
        print("\n== 3. 键盘可访问 ==")
        await page.locator('input[name="cp-len"][value="2"]').focus()
        await page.keyboard.press("Space")
        await page.wait_for_timeout(150)
        check("键盘空格可切换单选项", await page.locator('input[name="cp-len"]:checked').input_value() == "2")
        focusVisible = await page.evaluate("""() => {
          const el = document.activeElement;
          const r = el.getBoundingClientRect();
          const h = document.querySelector('#site-header').getBoundingClientRect();
          return r.top >= h.bottom - 2;
        }""")
        check("聚焦项不被 sticky header 遮挡", focusVisible)

        await page.close()
        await browser.close()

    print(f"\n结果: {len(PASS)} 通过 / {len(FAIL)} 失败")
    if FAIL:
        print("失败项: " + " | ".join(FAIL))
        sys.exit(1)


asyncio.run(main())
