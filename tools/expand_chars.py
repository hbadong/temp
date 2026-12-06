# -*- coding: utf-8 -*-
"""把 tools/new_chars.tsv 补进 bin/build_data.php 的字库源表。
拼音 <- Unihan kMandarin；笔画 <- cnchar；部首键/性别/寓意 由人工指定。"""
import io, re, json, subprocess, sys, os
HERE = os.path.dirname(os.path.abspath(__file__)); ROOT = os.path.dirname(HERE)
KEYS = {'cao','mu','zhu','he','si','jinbu','zhou','gong','huo','xin','li','nv','mueye','tu',
        'shan','shi','tian','fu','yu','mian','yang','jin','jinp','dao','li2','kou','yan','bei',
        'bai','you','shuip','shui','yurain','zi','yue','yufish','xuan'}

def main():
    src = io.open(os.path.join(ROOT, 'bin/build_data.php'), encoding='utf-8').read()
    body = src.split("<<<'TSV'", 1)[1].split('TSV;', 1)[0]
    havlines = [l.strip() for l in body.strip().split('\n') if l.strip()]
    have = [l.split('|') for l in havlines]
    havec = {r[0] for r in have}
    new = [l.strip().split('|') for l in io.open(os.path.join(HERE,'new_chars.tsv'), encoding='utf-8') if l.strip()]

    # 去重：与现有字库、以及本批内部
    seen, keep, dupe = set(), [], []
    for r in new:
        if len(r) != 4: raise SystemExit('字段数不对: %r' % r)
        c, k, g, m = r
        if c in havec or c in seen: dupe.append(c); continue
        if k not in KEYS: raise SystemExit('未知部首键 %s (%s)' % (k, c))
        if g not in ('m','f','u'): raise SystemExit('性别取值非法 %s (%s)' % (g, c))
        if len(c) != 1: raise SystemExit('非单字: %r' % c)
        seen.add(c); keep.append(r)
    chars = [r[0] for r in keep]

    sys.path.insert(0, HERE)
    from unihan import load
    d = load()
    py = {}
    for c in chars:
        u = d.get(c, {})
        v = u.get('kMandarin','') or ''
        if not v:
            hp = u.get('kHanyuPinyin','')
            mm = re.search(r':([a-zāáǎàēéěèīíǐìōóǒòūúǔùǖǘǚǜü]+)', hp)
            v = mm.group(1) if mm else ''
        py[c] = v.split()[0] if v else ''

    json.dump(chars, io.open('/tmp/_ch.json','w'))
    js = ("const c=require('cnchar');const a=require('/tmp/_ch.json');const o={};"
          "for(const x of a){let s=null;try{s=c.stroke(x);}catch(e){}o[x]=s;}"
          "console.log(JSON.stringify(o));")
    out = subprocess.run(['node','-e',js], capture_output=True, text=True, cwd=HERE, timeout=300)
    st = json.loads(out.stdout.strip().split('\n')[-1])
    # 质量闸：只收 cnchar 能给出简体笔画的字。
    # 笔画要喂进三才五格评分，宁可少收也不收口径存疑的字——
    # 试过用 Unihan 兜底，但它的 kTotalStrokes 在这批字上会出错
    # （溦应为 16 笔却给 13，寯应为 13 笔却给 15），无法逐字信任。
    drop = [c for c in chars if not st.get(c)]
    if drop:
        print('  因缺笔画剔除 %d 字: %s' % (len(drop), ''.join(drop)))
        keep = [r for r in keep if r[0] not in set(drop)]
        chars = [r[0] for r in keep]

    miss_py = [c for c in chars if not py[c]]
    miss_st = [c for c in chars if not st.get(c)]
    print('新增 %d 字（跳过重复 %d）' % (len(keep), len(dupe)))
    if dupe: print('  重复:', ''.join(dupe))
    if miss_py: print('  缺拼音:', ''.join(miss_py))
    if miss_st: print('  缺笔画:', ''.join(miss_st))

    lines = ['%s|%s|%d|%s|%s|%s' % (c, py[c], int(st[c]), k, g, m) for c, k, g, m in keep]
    merged = '\n'.join(havlines) + '\n' + '\n'.join(lines) + '\n'
    io.open(os.path.join(HERE,'merged.tsv'), 'w', encoding='utf-8').write(merged)
    print('合并后总计 %d 字' % (len(have) + len(keep)))
    return len(have) + len(keep)

if __name__ == '__main__':
    main()
