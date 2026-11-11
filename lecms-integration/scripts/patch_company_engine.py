#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
公司起名引擎 v3 补丁（可重复执行）

把 engine.7.js 中「公司起名 v2」整块替换为 v3：
  - cpHot / cpCharInfo              内部工具
  - E.estimateCompanyDup            企业字号重名风险估算（算法估算，非注册数据）
  - E.analyzeCompanyName            完整企业名称四段结构解析 + 受限字样检查
  - E.generateCompany               返回完整报告卡数据（逐字详解/六维评分/核名/商标/核验/避让）
"""
import re
import subprocess
import sys

SRC = "/var/www/lecms/view/haoiming/js/engine.7.js"
BEGIN = "/* 公司起名 v3（2026-11）：完整报告卡 + 企业重名风险估算 ===== */"
END = "/* ===== 公司起名 v3 END ===== */"
OLD_BEGIN = "/* 公司起名 v2：法人八字参与 */"

V3_JS = r'''/* 公司起名 v3（2026-11）：完整报告卡 + 企业重名风险估算 ===== */
/* 口径：纯前端算法估算，不含任何真实工商注册数据；名称能否注册以登记机关为准。
   输出：名称四段结构 / 逐字详解 / 六维评分 / 核名规则 / 商标域名核查 /
         官方与第三方核验入口 / 近似名称与避让建议。 */

  /* 高频字号索引（懒加载） */
  var _CP_HOT = null;
  function cpHot() {
    if (_CP_HOT) return _CP_HOT;
    const hc = HM.COMPANY_HOT_CHARS || {};
    const chars = {}, words = {};
    Object.keys(hc).forEach(lv => (hc[lv] || []).forEach(c => {
      chars[c] = Math.max(chars[c] || 0, parseInt(lv, 10));
    }));
    (HM.COMPANY_HOT_WORDS || []).forEach(w => { words[w] = 1; });
    _CP_HOT = { chars, words };
    return _CP_HOT;
  }

  /* 已知企业字号命中：返回来源类型（用户反馈 / 公开知名企业），未命中返回空串 */
  function cpKnown(body) {
    const K = HM.COMPANY_KNOWN_NAMES || {};
    if ((K.reported || []).indexOf(body) >= 0) return "用户反馈的已存在字号";
    if ((K.wellknown || []).indexOf(body) >= 0) return "公开知名的企业/品牌字号";
    return "";
  }
  /* 高饱和常见组合命中（非特定企业记录，仅因核名重复率极高而避让） */
  function cpSaturated(body) {
    const K = HM.COMPANY_KNOWN_NAMES || {};
    return (K.saturated || []).indexOf(body) >= 0;
  }

  /* 字库查字：企业专用字可能不在 704 字库，优雅降级 */
  function cpCharInfo(c) {
    const x = (HM.CHARS || []).find(o => o.c === c);
    if (x) return { c, k: x.k, w: x.w, p: x.p, g: x.g, m: x.m, inDict: true };
    return { c, k: null, w: null, p: null, g: null,
             m: "该字未收录于本站常用字库，笔画与五行请以康熙字典为准", inDict: false };
  }

  /* 企业字号重名风险估算：0-100，越高越易与已有企业撞名（算法估算，非注册数据） */
  E.estimateCompanyDup = function (body, industry) {
    const H = cpHot();
    const known = cpKnown(body);
    const chars = Array.from(body || "");
    let sc = 12;
    const reasons = [], hotChars = [];
    chars.forEach(c => {
      const lv = H.chars[c] || 0;
      if (lv === 2) { sc += 20; hotChars.push(c); }
      else if (lv === 1) { sc += 8; hotChars.push(c); }
    });
    if (hotChars.length) reasons.push("含常见高饱和用字「" + hotChars.join("、") + "」");
    if (H.words[body]) { sc += 26; reasons.push("「" + body + "」属于常见吉祥字号组合"); }
    else {
      for (let i = 0; i < chars.length - 1; i++) {
        const pair = chars[i] + chars[i + 1];
        if (H.words[pair]) { sc += 12; reasons.push("含常见组合「" + pair + "」"); break; }
      }
    }
    if (chars.length === 2) { sc += 16; reasons.push("两字字号是工商登记的主流，基数最大"); }
    else if (chars.length === 3) sc += 5;
    else if (chars.length >= 4) { sc -= 8; reasons.push("三字以上字号区分度相对更好"); }
    const ind = (HM.INDUSTRY || {})[industry];
    if (ind && ind.chars) {
      const hit = chars.filter(c => ind.chars.indexOf(c) >= 0);
      if (hit.length) { sc += 10; reasons.push("含行业通用字「" + hit.join("、") + "」，同业重复率偏高"); }
    }
    if (chars.length === 2 && chars[0] === chars[1]) { sc += 14; reasons.push("叠字字号辨识度低"); }
    /* 行业高饱和字校准：两个常见行业字拼成的两字组合，实际核名撞名率明显偏高 */
    const ih = (HM.COMPANY_IND_HOT || {})[industry] || [];
    if (ih.length) {
      const ihHit = chars.filter(c => ih.indexOf(c) >= 0);
      if (ihHit.length >= 2) { sc += 22; reasons.push("由「" + ihHit.join("、") + "」等行业常见字拼成，实际核名撞名率明显偏高"); }
      else if (ihHit.length === 1) sc += 6;
    }
    /* 命中已知企业字号清单：这是确定性提示，不再是估算分数 */
    if (known) {
      sc = Math.max(sc, 92);
      reasons.unshift("「" + body + "」已命中已知企业字号避让清单（" + known + "），存在同名/近似企业记录");
    }
    sc = Math.max(3, Math.min(98, Math.round(sc)));
    const level = sc >= 65 ? "高" : sc >= 40 ? "中" : "低";
    const cls = ((HM.COMPANY_TRADEMARK || {})[industry] || [35]).join("、");
    const advice = [];
    if (known) {
      advice.push("该字号已有公开记录的企业使用，建议直接更换字号，或改为三字以上并加入辨识度高的字");
      advice.push("请通过下方官方渠道核实同名/近似企业的具体主体、行业与登记状态，再决定核名方案");
    } else if (sc >= 65) {
      advice.push("建议改为三字及以上字号，或替换其中的高饱和字");
      advice.push("核名前按「字号 + 行业」做同城同业检索，并准备 3-5 个备选字号");
    } else if (sc >= 40) {
      advice.push("可保留，但建议增加一个辨识度较高的字形成差异");
      advice.push("同步核查商标第 " + cls + " 类与域名、平台账号是否已被占用");
    } else {
      advice.push("字号区分度较好，仍建议在官方平台做一次同名与近似名称确认");
    }
    const similar = [];
    similar.push(body + "（同行政区划 · 同行业）");
    ["新", "大", "国际", "集团"].forEach(m => similar.push(m + body));
    const first = cpCharInfo(chars[0] || "");
    if (first.p) {
      const alt = (HM.CHARS || []).find(o => o.c !== chars[0] && o.p === first.p);
      if (alt) similar.push(alt.c + (chars[1] || "") + "（音近，按近似名称处理）");
    }
    return {
      score: sc, level, reasons, hotChars, advice,
      known: known || "",                  // 非空表示命中已知企业字号（确定性提示）
      saturated: cpSaturated(body),       // 高饱和常见组合
      similar: Array.from(new Set(similar)).slice(0, 6),
      note: known
        ? "该字号已在本站已知企业字号避让清单中；清单为公开知名企业/品牌字号、用户反馈样本与高饱和组合的有限集合，非工商登记全量数据，具体同名企业请以国家企业信用信息公示系统核验为准。"
        : (HM.COMPANY_DISCLAIMER || "算法估算，非工商注册数据、非同名企业查询结果")
    };
  };

  /* 完整企业名称解析（独立查重页用）：行政区划 + 字号 + 行业 + 组织形式 */
  E.analyzeCompanyName = function (full) {
    const s = (full || "").trim();
    const out = { original: s, region: "", body: "", industryLabel: "", form: "", issues: [], valid: false };
    if (!s) { out.issues.push("请输入公司名称或字号"); return out; }
    let rest = s;
    const forms = HM.COMPANY_FORMS || [];
    for (const f of forms) {
      if (f.short && rest.endsWith(f.short)) { out.form = f.short; rest = rest.slice(0, -f.short.length); break; }
      if (f.n && rest.endsWith(f.n)) { out.form = f.n; rest = rest.slice(0, -f.n.length); break; }
    }
    const tails = [];
    Object.keys(HM.INDUSTRY || {}).forEach(k => (HM.INDUSTRY[k].tails || []).forEach(t => tails.push(t)));
    tails.sort((a, b) => b.length - a.length);
    for (const t of tails) {
      if (rest.endsWith(t)) { out.industryLabel = t; rest = rest.slice(0, -t.length); break; }
    }
    const regions = (HM.COMPANY_REGIONS || []).slice().sort((a, b) => b.length - a.length);
    for (const r of regions) {
      if (rest.startsWith(r)) { out.region = r; rest = rest.slice(r.length); break; }
    }
    out.body = rest.trim();
    if (!out.body) out.issues.push("未能识别出字号，请检查名称是否填写完整");
    else if (Array.from(out.body).length < 2) out.issues.push("字号一般应由两个以上汉字组成");
    const restricted = ["中国", "中华", "全国", "国家", "国际", "中央", "国务院", "解放军"];
    const hits = restricted.filter(k => s.indexOf(k) >= 0);
    if (hits.length) out.issues.push("含受限字样「" + hits.join("、") + "」，一般需满足特定条件方可使用");
    const limits = (HM.COMPANY_RULES ? HM.COMPANY_RULES.limited : []) || [];
    const lhits = limits.filter(k => s.indexOf(k) >= 0);
    if (lhits.length) out.issues.push("含「" + lhits.join("、") + "」等需前置审批或资质匹配的字样");
    out.valid = !!out.body && !out.issues.some(x => x.indexOf("未能识别") >= 0);
    return out;
  };

  /* 生成公司名称（v3）：返回完整报告卡数据 */
  E.generateCompany = function (industry, core, limit, legal, opts) {
    limit = limit || 9;
    opts = opts || {};
    const ind = (HM.INDUSTRY || {})[industry] || HM.INDUSTRY.tech;
    const H = cpHot();
    const aus = shuffle((HM.AUSPICIOUS || []).slice());
    const indc = shuffle((ind.chars || []).slice());
    const region = opts.region || "";
    const formObj = (HM.COMPANY_FORMS || []).find(f => f.n === opts.form || f.short === opts.form);
    const form = formObj ? formObj.short : "有限公司";
    const len = opts.len === 3 ? 3 : 2;
    const avoidHot = !!opts.avoidHot;
    let legalFavor = null;
    if (legal && legal.birth) { try { legalFavor = E.bazi(legal.birth).favorable; } catch (e) {} }
    const tails = ind.tails || ["科技"];
    const coldPool = (HM.CHARS || []).filter(x => !H.chars[x.c]).map(x => x.c);
    const seen = {}, out = [];

    /* 生成 3 倍候选后按「重名风险低 → 综合分高」择优返回，保证推荐结果避开明显重名字号 */
    for (let i = 0; out.length < limit * 3 && i < limit * 160; i++) {
      let body;
      if (len === 3) {
        const a = core || indc[i % indc.length];
        const b = aus[(i * 3) % aus.length];
        const d = coldPool.length ? coldPool[(i * 7) % coldPool.length] : aus[(i * 5 + 1) % aus.length];
        body = a + b + d;
      } else {
        const a = core || indc[i % indc.length];
        const b = avoidHot && coldPool.length ? coldPool[(i * 7) % coldPool.length] : aus[i % aus.length];
        body = a + b;
      }
      const arr = Array.from(body);
      if (arr.length !== len || new Set(arr).size !== arr.length) continue;
      if (core && body.charAt(0) !== core) continue;
      if (avoidHot && arr.some(c => H.chars[c] === 2)) continue;
      const tail = tails[i % tails.length];
      const name = region + body + tail + form;
      if (seen[name]) continue;
      seen[name] = 1;
      /* 硬性避让：已知企业字号（含用户反馈实例）与高饱和常见组合一律不推荐 */
      if (cpKnown(body) || cpSaturated(body)) continue;

      const chars = arr.map(cpCharInfo);
      const wg = E.wuge(body);
      const ph = E.phoneticScore(body);
      const dup = E.estimateCompanyDup(body, industry);
      const risks = (HM.COMPANY_RISK_WORDS || []).filter(r => body.indexOf(r.w) >= 0)
        .map(r => r.w + "：" + r.r);
      const dims = {
        "数理": wg ? wg.score : 72,
        "音律": ph.score,
        "行业适配": Math.min(98, 66 + arr.filter(c => (ind.chars || []).indexOf(c) >= 0).length * 14
          + (chars.some(x => x.w === ind.wuxing) ? 8 : 0)),
        "传播力": Math.max(42, 96 - arr.length * 4 - chars.filter(x => !x.inDict).length * 12
          - chars.reduce((a, x) => a + (x.k !== null && x.k > 14 ? 4 : 0), 0)),
        "谐音安全": Math.max(35, 100 - risks.length * 22 - ph.issues.length * 6),
        "重名安全": 100 - dup.score
      };
      if (legalFavor) dims["法人喜用"] = (chars[0] && chars[0].w === legalFavor) ? 96 : 74;
      const weights = { "数理": .18, "音律": .12, "行业适配": .16, "传播力": .16,
                        "谐音安全": .12, "重名安全": .18, "法人喜用": .08 };
      let total = 0, wsum = 0;
      Object.keys(dims).forEach(k => { const w = weights[k] || .1; total += dims[k] * w; wsum += w; });
      const score = Math.round(Math.max(52, Math.min(98, total / wsum)));

      const naming = [
        "名称结构：" + (region ? region + " + " : "") + body + " + " + tail + " + " + form,
        "字号由 " + arr.length + " 个汉字组成，符合「两个以上汉字」的基本要求",
        "同行政区划、同行业内，字号相同或读音近似一般不予核准"
      ];
      if (dup.level === "高") naming.push("该字号重名风险较高，建议优先准备备选字号");
      if (chars.some(x => !x.inDict)) naming.push("含本站字库未收录字，笔画/五行请另查康熙字典");
      ((HM.COMPANY_RULES || {}).similar || []).slice(0, 2).forEach(x => naming.push(x));

      const cls = (HM.COMPANY_TRADEMARK || {})[industry] || [35];
      const clsNames = HM.TRADEMARK_CLASS_NAMES || {};
      const trademark = {
        classes: cls.map(n => ({ n, name: clsNames[n] || "" })),
        checklist: [
          "在第 " + cls.join("、") + " 类检索同名/近似商标是否已注册",
          "核查 .com / .cn 域名是否可注册，以及常见后缀变体",
          "核查微信、抖音、小红书等平台账号名是否已被占用",
          "若计划出海，同步检索目标市场商标与英文译名"
        ]
      };
      const q = encodeURIComponent(body);
      const verify = (HM.COMPANY_VERIFY || []).map(v => ({
        g: v.g, label: v.label, note: v.note, official: !!v.official,
        url: v.url.replace("{q}", q)
      }));
      const alternatives = [];
      for (let j = 0; alternatives.length < 4 && j < 50; j++) {
        const a2 = indc[(i + j + 1) % indc.length];
        const b2 = coldPool.length ? coldPool[(i * 7 + j * 3) % coldPool.length] : aus[(j + 2) % aus.length];
        const alt = len === 3 ? a2 + b2 + aus[(j + 5) % aus.length] : a2 + b2;
        const aa = Array.from(alt);
        if (alt !== body && aa.length === len && new Set(aa).size === aa.length
            && !H.words[alt] && !cpKnown(alt) && !cpSaturated(alt)
            && alternatives.indexOf(alt) < 0) alternatives.push(alt);
      }
      const reason = "行业字「" + arr[0] + "」× 吉祥字「" + arr.slice(1).join("") + "」；数理 "
        + (wg ? wg.score : 72) + " 分，音律 " + ph.score + " 分，重名风险" + dup.level;

      out.push({
        name, body, region, industryLabel: tail, form, score, wg: wg ? wg.score : 72,
        phonetic: ph, chars, dims, dup, risks, naming, trademark, verify,
        alternatives, reason, indName: ind.name, indDesc: ind.desc, indAvoid: ind.avoid,
        core: core || "", wuxing: ind.wuxing
      });
    }
    /* 已知企业字号已硬性排除；剩余候选优先推荐重名风险低者，其次综合分高者 */
    out.sort((a, b) => (a.dup.score - b.dup.score) || (b.score - a.score));
    return out.slice(0, limit);
  };
/* ===== 公司起名 v3 END ===== */
'''


def main():
    s = open(SRC, encoding="utf-8").read()

    # 幂等：若已有 v3 块，先移除，并记住原插入位置
    insert_at = None
    if BEGIN in s:
        insert_at = s.index(BEGIN)
        j = s.index(END) + len(END)
        s = s[:insert_at] + s[j:]

    # 首次替换：移除旧 v2 块并插入 v3
    if OLD_BEGIN in s:
        i = s.index(OLD_BEGIN)
        m = re.search(r"\n\};\s*", s[i:])
        if not m:
            print("ERROR: 未找到 v2 块结束", file=sys.stderr)
            sys.exit(1)
        j = i + m.end()
        s = s[:i] + V3_JS + "\n" + s[j:]
    elif insert_at is not None:
        # 后续重复执行：v2 锚点已不存在，把新 v3 插回原位置
        s = s[:insert_at] + V3_JS + "\n" + s[insert_at:]
    else:
        print("ERROR: 既无 v2 注释也无历史 v3 插入点，无法定位", file=sys.stderr)
        sys.exit(1)

    open(SRC, "w", encoding="utf-8").write(s)

    check = (
        "global.window=global; global.HM_DATA={}; global.HM_ENGINE={};"
        "const fs=require('fs');"
        "eval(fs.readFileSync(process.argv[1],'utf8'));"      # data
        "eval(fs.readFileSync(process.argv[2],'utf8'));"      # engine
        "const E=global.HM_ENGINE;"
        "const r=E.generateCompany('tech','',9,null,{region:'杭州',form:'有限责任公司',len:2});"
        "console.log('生成条数:',r.length,'| 首名:',r[0].name,'| 综合分:',r[0].score,"
        "'| 重名风险:',r[0].dup.level+r[0].dup.score,'| 六维:',Object.keys(r[0].dims).length,"
        "'| 核验入口:',r[0].verify.length,'| 商标类别:',r[0].trademark.classes.length,"
        "'| 备选字号:',r[0].alternatives.length);"
        "const a=E.analyzeCompanyName('杭州云禾科技有限责任公司');"
        "console.log('名称解析:',JSON.stringify({region:a.region,body:a.body,ind:a.industryLabel,form:a.form,issues:a.issues.length}));"
        "const d=E.estimateCompanyDup('华盛','tech');console.log('高频字号风险:',d.score,d.level);"
        "const k=E.estimateCompanyDup('极睿','tech');console.log('已知字号命中:',k.score,k.level,k.known);"
        "console.log('推荐结果含已知字号:',r.some(x=>E.estimateCompanyDup(x.body,'tech').known));"
    )
    r = subprocess.run(
        ["node", "-e", check,
         "/var/www/lecms/view/haoiming/js/data.7.js", SRC],
        capture_output=True, text=True,
    )
    print(r.stdout.strip() or r.stderr.strip())
    if r.returncode != 0:
        sys.exit(1)
    print("写入完成:", SRC)


if __name__ == "__main__":
    main()
