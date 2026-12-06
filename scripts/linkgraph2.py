#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""内链拓扑复测：基于 data/edges.jsonl（全量非名字页 4168 + 抽样名字页 900）计算结构指标。"""
import json, sqlite3, urllib.parse, collections, statistics, sys

def norm(p):
    p = urllib.parse.unquote(p)
    p = p.split('#')[0].split('?')[0]
    if not p.startswith('/'):
        p = '/' + p
    if len(p) > 1 and not p.endswith('/') and '.' not in p.split('/')[-1]:
        p += '/'
    return p

def section(p):
    seg = p.strip('/').split('/')[0] if p.strip('/') else '(root)'
    if p == '/':
        return '首页'
    if seg == 'mingzi':
        parts = p.strip('/').split('/')
        return '名字详情' if len(parts) > 1 else '名字列表'
    if seg == 'xingshi':
        parts = p.strip('/').split('/')
        return '姓氏页' if len(parts) == 2 else '姓氏分面'
    if seg == 'zi':
        return '单字页'
    if seg == 'zidian':
        parts = p.strip('/').split('/')
        return '字库首页' if len(parts) == 1 else '字库分面'
    return seg

rows = [json.loads(l) for l in open('data/edges.jsonl', encoding='utf-8')]
pages = {}          # norm path -> raw key
for r in rows:
    pages[norm(r['p'])] = r['p']
# 名字页全集（DB）
c = sqlite3.connect('file:storage/qiming.sqlite?mode=ro', uri=True)
name_ids = [x[0] for x in c.execute('SELECT id FROM qm_name ORDER BY id')]
for i in name_ids:
    pages.setdefault(f'/mingzi/{i}/', f'/mingzi/{i}/')

# 抓取样本：非名字页全量，名字页 900 抽样
crawled = set(norm(r['p']) for r in rows)
crawled_mingzi = set(p for p in crawled if section(p) == '名字详情')
all_mingzi = set(p for p in pages if section(p) == '名字详情')

print(f'URL 全集 {len(pages)}（其中名字详情 {len(all_mingzi)}）')
print(f'已抓页面 {len(crawled)}（非名字页 {len(crawled)-len(crawled_mingzi)}，名字页抽样 {len(crawled_mingzi)}）')
print(f'带 ?page= 的 URL 数 {sum(1 for p in pages if "?" in pages[p])}')

# 建图：仅用已抓页面的出链
inlinks = collections.Counter()      # 目标 -> 入链来源页数
in_src = collections.defaultdict(set)
anchor_all = collections.defaultdict(list)   # 目标 -> 锚文本列表
outdeg = {}
for r in rows:
    src = norm(r['p'])
    tgts = collections.OrderedDict()
    for tgt, anc in r['links']:
        t = norm(tgt)
        if t == src:
            continue
        if t not in tgts:
            tgts[t] = anc
    outdeg[src] = len(tgts)
    for t, anc in tgts.items():
        inlinks[t] += 1
        in_src[t].add(src)
        anchor_all[t].append((src, anc))

json.dump({'pages': list(pages), 'inlinks': dict(inlinks), 'outdeg': outdeg},
          open('data/topo_cache.json', 'w', encoding='utf-8'), ensure_ascii=False)

# 1) 分栏目入链分布
bysec = collections.defaultdict(list)
for p in pages:
    bysec[section(p)].append(inlinks.get(p, 0))
print('\n=== 分栏目入链分布（入链数=指向该页的已抓页面数）===')
print(f'{"栏目":<12}{"页数":>7}{"入链0":>8}{"0占比":>8}{"中位":>6}{"均值":>7}{"最大":>7}')
for s, v in sorted(bysec.items(), key=lambda kv: -len(kv[1])):
    z = sum(1 for x in v if x == 0)
    print(f'{s:<12}{len(v):>7}{z:>8}{z/len(v)*100:>7.1f}%{statistics.median(v):>6.0f}{statistics.mean(v):>7.2f}{max(v):>7}')

# 2) 孤岛页（入链=0，排除 ?page= 分页 URL）
orphan = [p for p in pages if inlinks.get(p, 0) == 0 and '?' not in pages[p]]
print(f'\n=== 孤岛页（入链=0，不含 ?page=）共 {len(orphan)} ===')
os_ = collections.Counter(section(p) for p in orphan)
for s, n in os_.most_common():
    print(f'  {s:<12}{n:>7}  (占该栏目 {n/len(bysec[s])*100:.1f}%)')

# 3) 首页 1 跳覆盖
home_outs = set()
for r in rows:
    if norm(r['p']) == '/':
        home_outs = set(norm(t) for t, a in r['links'] if norm(t) != '/')
print(f'\n=== 首页直达：{len(home_outs)} 个唯一 URL，占全站 {len(home_outs)/len(pages)*100:.1f}% ===')
hc = collections.Counter(section(p) for p in home_outs)
print('  ' + ', '.join(f'{s}:{n}' for s, n in hc.most_common()))

# 4) BFS 深度（从首页，走已抓页面的出链）
adj = {}
for r in rows:
    src = norm(r['p'])
    adj[src] = [norm(t) for t, a in r['links'] if norm(t) != src]
depth = {'/': 0}
q = collections.deque(['/'])
while q:
    u = q.popleft()
    for v in adj.get(u, []):
        if v not in depth:
            depth[v] = depth[u] + 1
            q.append(v)
dd = collections.defaultdict(collections.Counter)
for p in pages:
    d = depth.get(p)
    dd[section(p)]['可达' if d is not None else '不可达'] += 1
    if d is not None:
        dd[section(p)][f'深度{d}'] += 1
print('\n=== BFS 点击深度（从首页，仅沿已抓页面出链）===')
for s in sorted(dd, key=lambda x: -len(bysec[x])):
    cnt = dd[s]
    reach = cnt.get('可达', 0); tot = len(bysec[s])
    depths = sorted([(int(k[2:]), v) for k, v in cnt.items() if k.startswith('深度')])
    dist = ' '.join(f'{k}层:{v}' for k, v in depths[:6])
    print(f'  {s:<12} 可达 {reach:>5}/{tot:<6} ({reach/tot*100:>5.1f}%)  {dist}')

# 5) 锚文本多样性
print('\n=== 锚文本多样性（按目标栏目）===')
print(f'{"栏目":<12}{"总锚文本":>10}{"唯一锚文本":>12}{"唯一/总":>9}')
for s in sorted(bysec, key=lambda x: -len(bysec[x])):
    tot = 0; uniq = set()
    for p in pages:
        if section(p) == s:
            for src, anc in anchor_all.get(p, []):
                tot += 1
                if anc:
                    uniq.add(anc)
    print(f'{s:<12}{tot:>10}{len(uniq):>12}{(len(uniq)/tot*100 if tot else 0):>8.1f}%')

# 6) 入链来源集中度：每个栏目最主要供血来源栏目
print('\n=== 入链来源集中度（各栏目 Top3 供血栏目）===')
for s in sorted(bysec, key=lambda x: -len(bysec[x])):
    src_cnt = collections.Counter()
    for p in pages:
        if section(p) != s:
            continue
        for src in in_src.get(p, ()):
            src_cnt[section(src)] += 1
    top = src_cnt.most_common(3)
    tot = sum(src_cnt.values())
    s2 = ' / '.join(f'{k}:{v}({v/tot*100:.0f}%)' for k, v in top) if tot else '—'
    print(f'  {s:<12} 总入链 {tot:>6}  {s2}')
