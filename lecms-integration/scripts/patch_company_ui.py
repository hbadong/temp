#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
公司起名 UI 补丁（可重复执行）

替换 main.7.js 的 initCompany，新增：
  - renderCompanyCard       完整报告卡渲染
  - initCompanyCheck        企业重名查询页初始化
  - DOMContentLoaded 注册 initCompanyCheck
"""
import re
import subprocess
import sys

SRC = "/var/www/lecms/view/haoiming/js/main.7.js"
ANCHOR = "  function initCompany() {"
TAIL = "  function legalFavorText(legal) {"
MARK_CALL = "    initCompany();"

NEW_JS = r'''  /* ---------- 公司起名 v3：完整报告卡 + 企业重名核验入口 ---------- */
  function initCompany() {
    const form = $("#form-company");
    if (!form) return;
    const box = $("#company-result");
    const EN = window.HM_ENGINE, D = window.HM_DATA;

    const run = () => {
      const ind = $("#cp-industry").value;
      const core = (($("#cp-core") && $("#cp-core").value) || "").trim().slice(0, 1);
      const region = (($("#cp-city") && $("#cp-city").value) || "").trim();
      const formSel = ($("#cp-form") && $("#cp-form").value) || "有限责任公司";
      const lenEl = document.querySelector('input[name="cp-len"]:checked');
      const len = lenEl ? +lenEl.value : 2;
      const avoidHot = $("#cp-avoid") ? $("#cp-avoid").checked : false;
      const legalName = (($("#cp-legal") && $("#cp-legal").value) || "").trim();
      const birthStr = (($("#cp-birth") && $("#cp-birth").value) || "");
      let legal = null;
      if (birthStr) {
        const [y, m, d] = birthStr.split("-").map(Number);
        legal = { name: legalName, birth: { y, m, d, h: 12 } };
      }
      const res = EN.generateCompany(ind, core, 9, legal,
        { region, form: formSel, len, avoidHot });
      if (!res.length) {
        box.innerHTML = '<p class="empty">当前筛选条件下未能生成名称，请放宽条件后重试。</p>';
        box.classList.add("on");
        return;
      }
      statsTrack("gongsi", ind);
      let favor = "";
      if (legal && legal.birth) {
        try { favor = " · 法人八字喜" + EN.bazi(legal.birth).favorable; } catch (e) {}
      }
      const K = D.COMPANY_KNOWN_NAMES || {};
      const avoidN = (K.wellknown || []).length + (K.reported || []).length + (K.saturated || []).length;
      box.classList.add("on");
      box.innerHTML =
        '<div class="cp-head"><h3>推荐公司名称（' + escHtml(D.INDUSTRY[ind].name) + favor + '）</h3>' +
        '<p class="cp-lead">每个名称均可一键跳转官方与第三方平台核验同名企业；展开可查看字号逐字详解、六维评分、工商核名规则、商标域名核查与避让建议。</p>' +
        '<p class="cp-avoidbar">已避让 <b>' + avoidN + '</b> 个已知企业字号与高饱和常见组合（含用户反馈的「极睿」、公开知名企业字号等），并优先推荐重名风险低的候选。清单为有限样本、非工商登记全量库，最终以官方核名结论为准。</p>' +
        '<p class="cp-disclaimer">' + escHtml(D.COMPANY_DISCLAIMER) + '</p></div>' +
        res.map(renderCompanyCard).join("");
      box.querySelectorAll("[data-cp-alt]").forEach(el => {
        el.addEventListener("click", () => {
          location.href = withShare(toolUrl("qiyechongming.html") + "?c=" + encodeURIComponent(el.dataset.cpAlt));
        });
      });
    };

    form.addEventListener("submit", e => { e.preventDefault(); run(); });
    const pre = new URLSearchParams(location.search);
    if (pre.get("c")) {
      const c = pre.get("c").trim();
      if ($("#cp-core") && c) $("#cp-core").value = c.slice(0, 1);
      run();
    }
  }

  /* 报告卡：逐字详解 / 六维评分 / 核名规则 / 商标域名 / 核验入口 / 避让建议 */
  function renderCompanyCard(r, i) {
    const D = window.HM_DATA;
    const dupCls = r.dup.level === "高" ? "hi" : r.dup.level === "中" ? "mid" : "lo";
    const dimBars = Object.keys(r.dims).map(k =>
      '<div class="six-score"><span>' + escHtml(k) + '</span><div class="bar"><i style="width:' +
      r.dims[k] + '%"></i></div><b>' + r.dims[k] + '</b></div>').join("");
    const charRows = r.chars.map(c =>
      '<tr><td class="cp-zi">' + escHtml(c.c) + '</td><td>' + (c.p ? escHtml(c.p) : "—") +
      '</td><td>' + (c.w ? escHtml(c.w) : "—") + '</td><td>' + (c.k !== null ? c.k : "—") +
      '</td><td class="cp-mean">' + escHtml(c.m) + '</td></tr>').join("");
    const verifyLinks = r.verify.map(v =>
      '<a class="cp-vbtn' + (v.official ? " cp-off" : "") + '" href="' + escHtml(v.url) +
      '" target="_blank" rel="noopener nofollow" title="' + escHtml(v.note) + '">' +
      escHtml(v.label) + (v.official ? '<em>官方</em>' : "") + '</a>').join("");
    const clsList = r.trademark.classes.map(c => "第 " + c.n + " 类 " + escHtml(c.name)).join("、");
    const naming = r.naming.map(x => '<li>' + escHtml(x) + '</li>').join("");
    const checklist = r.trademark.checklist.map(x => '<li>' + escHtml(x) + '</li>').join("");
    const advice = r.dup.advice.map(x => '<li>' + escHtml(x) + '</li>').join("");
    const similar = r.dup.similar.map(x => '<span class="cp-sim">' + escHtml(x) + '</span>').join("");
    const reasons = r.dup.reasons.length
      ? r.dup.reasons.map(x => '<li>' + escHtml(x) + '</li>').join("")
      : '<li>未命中常见高饱和用字，字号组合相对少见</li>';
    const alts = r.alternatives.map(a =>
      '<button type="button" class="cp-alt" data-cp-alt="' + escHtml(a) + '">' + escHtml(a) + '</button>').join("");
    const rulesBanned = (D.COMPANY_RULES.banned || []).slice(0, 5).map(b =>
      '<li><b>' + escHtml(b.t) + '</b>：' + escHtml(b.d) + '</li>').join("");
    const riskTags = r.risks.length
      ? '<span class="n-tag dup-hi" title="' + escHtml(r.risks.join("；")) + '">谐音歧义 ' + r.risks.length + ' 项</span>'
      : "";
    return `
    <div class="name-card cp-card">
      <div class="name-main">
        <span class="name-rank">${i + 1}</span>
        <b class="name-text">${escHtml(r.name)}</b>
        <span class="name-score s${r.score >= 90 ? "hi" : r.score >= 75 ? "mid" : "low"}">${r.score}分</span>
      </div>
      <div class="name-sub">${escHtml(r.reason)}</div>
      <div class="cp-tags">
        <span class="n-tag dup-${dupCls}" title="${escHtml(r.dup.note)}">重名风险 ${r.dup.level} · ${r.dup.score}/100</span>
        <span class="n-tag">字号 ${escHtml(r.body)}</span>
        <span class="n-tag">行业 ${escHtml(r.indName)}</span>
        <span class="n-tag">${escHtml(r.form)}</span>
        ${riskTags}
      </div>
      <div class="cp-verify">
        <div class="cp-vtitle">一键核验同名企业 / 商标 / 域名</div>
        <div class="cp-vlinks">${verifyLinks}</div>
        <p class="cp-vnote">${escHtml(r.dup.note)}</p>
      </div>
      <details class="cp-details">
        <summary>展开起名详细信息：逐字详解 · 六维评分 · 工商核名 · 商标域名 · 避让建议</summary>

        <h4>① 字号逐字详解</h4>
        <table class="cp-table"><thead><tr><th>字</th><th>拼音</th><th>五行</th><th>康熙笔画</th><th>字义 / 寓意</th></tr></thead>
        <tbody>${charRows}</tbody></table>
        <p class="cp-hint">行业命名要点：${escHtml(r.indDesc)} ${escHtml(r.indAvoid)}</p>

        <h4>② 六维评分明细</h4>
        ${dimBars}
        <p class="cp-hint">五格数理 ${r.wg} 分${r.phonetic.issues.length ? "；音律提示：" + escHtml(r.phonetic.issues.join("、")) : "；音律谐畅"}。综合分由六维加权得出，属算法演示口径。</p>

        <h4>③ 工商核名规则</h4>
        <ul class="cp-list">${naming}</ul>
        <p class="cp-hint">名称标准结构：${escHtml(D.COMPANY_RULES.structure)}</p>
        <div class="cp-fold"><b>常见禁用 / 限用情形</b><ul class="cp-list">${rulesBanned}</ul></div>
        <p class="cp-hint">近似名称示例（这些写法通常仍被判定为近似）：</p>
        <div class="cp-sims">${similar}</div>

        <h4>④ 商标与域名核查清单</h4>
        <p class="cp-hint">建议优先核查类别：${clsList}</p>
        <ul class="cp-list">${checklist}</ul>

        <h4>⑤ 重名风险与避让建议</h4>
        <div class="cp-riskline"><b>风险等级 ${r.dup.level}（${r.dup.score}/100）</b></div>
        <p class="cp-hint">风险因素：</p><ul class="cp-list">${reasons}</ul>
        <p class="cp-hint">避让建议：</p><ul class="cp-list">${advice}</ul>
        <p class="cp-hint">备选低饱和字号（点击可单独做重名估算）：</p>
        <div class="cp-alts">${alts}</div>
      </details>
    </div>`;
  }

  /* ---------- 企业重名查询：撞名估算 + 官方核验入口 ---------- */
  function initCompanyCheck() {
    const form = $("#form-cpcheck");
    const box = $("#cpcheck-result");
    if (!form || !box) return;
    const EN = window.HM_ENGINE, D = window.HM_DATA;

    const run = () => {
      const raw = (($("#cpc-name") && $("#cpc-name").value) || "").trim();
      if (!raw) { box.innerHTML = '<p class="empty">请输入公司名称或字号。</p>'; return; }
      const parsed = EN.analyzeCompanyName(raw);
      const body = parsed.body || raw;
      const indKey = Object.keys(D.INDUSTRY).find(k =>
        (D.INDUSTRY[k].tails || []).some(t => parsed.industryLabel === t)) || "tech";
      const dup = EN.estimateCompanyDup(body, indKey);
      statsTrack("cpcheck", body);
      document.title = body + "企业重名查询_" + body + "公司名同名风险估算 - 好名网";
      setMeta("description", dup.known
        ? body + "已命中已知企业字号避让清单（" + dup.known + "），存在同名/近似企业记录；本站不再将其用于生成推荐名称，附国家企业信用信息公示系统等官方核验入口与更换字号建议。清单非工商注册全量数据。"
        : body + "的公司名称重名风险估算：高饱和用字、同业重复率与近似名称分析，附国家企业信用信息公示系统等官方核验入口与降低撞名建议。数据为算法估算，非工商注册数据。");
      addJsonLd("ld-cpcheck", { "@context": "https://schema.org", "@type": "WebPage", "name": body + "企业重名查询" });

      const lvCls = dup.known ? "hi" : dup.level === "高" ? "hi" : dup.level === "中" ? "mid" : "lo";
      const levelText = dup.known ? "该字号已有公开记录的企业使用，建议直接更换字号"
        : dup.level === "高" ? "该字号属于高饱和组合，建议优先准备备选"
        : dup.level === "中" ? "存在一定撞名可能，建议增加辨识度" : "区分度较好，仍建议做一次官方确认";
      const q = encodeURIComponent(body);
      const verifyLinks = (D.COMPANY_VERIFY || []).map(v =>
        '<a class="cp-vbtn' + (v.official ? " cp-off" : "") + '" href="' +
        escHtml(v.url.replace("{q}", q)) + '" target="_blank" rel="noopener nofollow" title="' +
        escHtml(v.note) + '">' + escHtml(v.label) + (v.official ? '<em>官方</em>' : "") + '</a>').join("");
      const issues = parsed.issues.length
        ? '<ul class="cp-list">' + parsed.issues.map(x => '<li>' + escHtml(x) + '</li>').join("") + '</ul>'
        : '<p class="cp-hint">未发现明显受限字样，仍以登记机关核名结论为准。</p>';
      const parts = (D.COMPANY_RULES.parts || []).map(p =>
        '<li><b>' + escHtml(p.n) + '</b>：' + escHtml(p.d) + ' <span class="cp-ex">例：' + escHtml(p.ex) + '</span></li>').join("");
      const similar = dup.similar.map(x => '<span class="cp-sim">' + escHtml(x) + '</span>').join("");
      const reasons = dup.reasons.length
        ? dup.reasons.map(x => '<li>' + escHtml(x) + '</li>').join("")
        : '<li>未命中常见高饱和用字</li>';
      const advice = dup.advice.map(x => '<li>' + escHtml(x) + '</li>').join("");
      const tips = (D.COMPANY_RULES.tips || []).map(x => '<li>' + escHtml(x) + '</li>').join("");
      const similarRules = (D.COMPANY_RULES.similar || []).map(x => '<li>' + escHtml(x) + '</li>').join("");

      box.classList.add("on");
      box.innerHTML = `
        <div class="cp-check">
          <h2>「${escHtml(body)}」企业重名风险估算</h2>
          <div class="cp-riskbig cp-${lvCls}">
            <div><b>${dup.level}</b> <span>${dup.score} / 100</span></div>
            <p>${escHtml(levelText)}</p>
          </div>
          ${dup.known ? `<div class="cp-known-warn"><b>⚠ 已命中已知企业字号（${escHtml(dup.known)}）</b><p>「${escHtml(body)}」已列入本站企业字号避让清单，不再用于生成推荐名称。该清单是公开知名企业/品牌字号、用户反馈样本与高饱和常见组合的有限集合，<b>不是工商登记全量库，也不是同名企业查询结论</b>；具体同名企业、所属行业与登记状态，请用下方官方渠道核验后再决定核名方案。</p></div>` : ""}
          <p class="cp-disclaimer">${escHtml(dup.note)}</p>

          <h3>① 名称结构解析</h3>
          <table class="cp-table"><tbody>
            <tr><th>输入名称</th><td>${escHtml(parsed.original)}</td></tr>
            <tr><th>行政区划</th><td>${escHtml(parsed.region || "未冠行政区划")}</td></tr>
            <tr><th>字号</th><td><b>${escHtml(body)}</b></td></tr>
            <tr><th>行业</th><td>${escHtml(parsed.industryLabel || "未识别（按通用行业估算）")}</td></tr>
            <tr><th>组织形式</th><td>${escHtml(parsed.form || "未填写")}</td></tr>
          </tbody></table>
          <div class="cp-fold"><b>名称四段结构说明</b><ul class="cp-list">${parts}</ul></div>
          <p class="cp-hint">合规提示：</p>${issues}

          <h3>② 重名风险因素</h3>
          <ul class="cp-list">${reasons}</ul>
          <p class="cp-hint">近似名称示例（通常按近似名称判定）：</p>
          <div class="cp-sims">${similar}</div>

          <h3>③ 一键核验：同名企业 / 商标 / 域名</h3>
          <div class="cp-vlinks">${verifyLinks}</div>
          <p class="cp-vnote">以上平台需各自完成登录/验证后查看；名称能否注册以市场监管机关核名结果为准。</p>

          <h3>④ 降低撞名的建议</h3>
          <ul class="cp-list">${advice}</ul>
          <ul class="cp-list">${tips}</ul>

          <h3>⑤ 近似名称判定规则（节选）</h3>
          <ul class="cp-list">${similarRules}</ul>
          <p class="cp-golink"><a class="btn-ghost" href="${toolUrl("gongsi.html")}">去公司起名，生成低重名名称</a>
          <a class="btn-ghost" href="${toolUrl("chongming.html")}?name=${encodeURIComponent(body.slice(0, 2))}">查人名重名估算</a></p>
        </div>`;
    };

    form.addEventListener("submit", e => { e.preventDefault(); run(); });
    const pre = new URLSearchParams(location.search);
    const c = pre.get("c");
    if (c) { $("#cpc-name").value = c; run(); }
  }

  /* 平台预览分享链接：站内跳转继承 sharecode，避免「链接不完整」403。
     仅处理相对链接；外站核验入口、锚点、协议链接一律跳过。部署到自有域名后
     location.search 无 sharecode，本逻辑自动空转，不影响任何线上行为。 */
  function inheritSharecode() {
    const sc = new URLSearchParams(location.search).get("sharecode");
    if (!sc) return;
    window.__SHARECODE__ = sc;
    document.querySelectorAll("a[href]").forEach(a => {
      const h = a.getAttribute("href") || "";
      if (!h || /^(https?:|\/\/|#|javascript:|mailto:)/i.test(h)) return;
      if (h.indexOf("sharecode=") >= 0) return;
      const hi = h.indexOf("#");
      const hash = hi >= 0 ? h.slice(hi) : "";
      const base = hi >= 0 ? h.slice(0, hi) : h;
      a.setAttribute("href", base + (base.indexOf("?") >= 0 ? "&" : "?") +
        "sharecode=" + encodeURIComponent(sc) + hash);
    });
  }
  function withShare(u) {
    const sc = window.__SHARECODE__ || new URLSearchParams(location.search).get("sharecode");
    if (!sc || u.indexOf("sharecode=") >= 0) return u;
    return u + (u.indexOf("?") >= 0 ? "&" : "?") + "sharecode=" + encodeURIComponent(sc);
  }

'''


def main():
    s = open(SRC, encoding="utf-8").read()

    if ANCHOR not in s or TAIL not in s:
        print("ERROR: 定位 initCompany / legalFavorText 失败", file=sys.stderr)
        sys.exit(1)
    i, j = s.index(ANCHOR), s.index(TAIL)
    s = s[:i] + NEW_JS + s[j:]   # 幂等：整块替换（含新块自身）

    if "initCompanyCheck();" not in s:
        if MARK_CALL not in s:
            print("ERROR: 未找到 initCompany 调用", file=sys.stderr)
            sys.exit(1)
        s = s.replace(MARK_CALL, MARK_CALL + "\n    initCompanyCheck();", 1)
    if "inheritSharecode();" not in s:
        s = s.replace("    initCompanyCheck();",
                      "    initCompanyCheck();\n    inheritSharecode();\n    setTimeout(inheritSharecode, 300);", 1)

    open(SRC, "w", encoding="utf-8").write(s)

    # 语法校验（不需要 DOM，只检查语法）
    r = subprocess.run(
        ["node", "-e", "new Function(require('fs').readFileSync(process.argv[1],'utf8')); console.log('main.7.js 语法 OK')", SRC],
        capture_output=True, text=True,
    )
    print(r.stdout.strip() or r.stderr.strip())
    if r.returncode != 0:
        sys.exit(1)
    print("写入完成:", SRC)


if __name__ == "__main__":
    main()
