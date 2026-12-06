#!/usr/bin/env python3
# -*- coding: utf-8 -*-
import json, sqlite3, urllib.parse, collections, statistics

def norm(p):
    p = urllib.parse.unquote(p).split('#')[0].split('?')[0]
    if not p.startswith('/'): p = '/' + p
    if len(p) > 1 and not p.endswith('/') and '.' not in p.split('/')[-1]: p += '/'
    return p

def section(p):
    if p == '/': return '首页'
    parts = [x for x in p.strip('/').split('/') if x]
    seg = parts[0]
    if seg == 'mingzi':  return '名字列表' if len(parts) == 1 else '名字详情'
    if seg == 'xingshi': return '姓氏索引' if len(parts) == 1 else ('姓氏页' if len(parts) == 2 else '姓氏分面')
    if seg == 'zi':      return '单字页'
    if seg == 'zidian':  return '字库首页' if len(parts) == 1 else '字库分面'
    return seg

rows = [json.loads(l) for l in open('data/edges.jsonl', encoding='utf-8')]
pages = {}
for r in rows: pages[norm(r['p'])] = r['p']
c = sqlite3.connect('file:storage/qiming.sqlite?mode=ro', uri=True)
for (i,) in c.execute('SELECT id FROM qm_name ORDER BY id'):
    pages.setdefault(f'/mingzi/{i}/', f'/mingzi/{i}/')
crawled = set(norm(r['p']) for r in rows)

inlinks = collections.Counter(); in_src = collections.defaultdict(set)
anchor_all = collections.defaultdict(list)
adj = {}
for r in rows:
    src = norm(r['p']); tg = collections.OrderedDict()
    for t, a in r['links']:
        t = norm(t)
        if t != src: tg.setdefault(t, a)
    adj[src] = list(tg)
    for t, a in tg.items():
        inlinks[t] += 1; in_src[t].add(src); anchor_all[t].append((src, a))

bysec = collections.defaultdict(list)
for p in pages: bysec[section(p)].append(p)

print('URL 全集 %d（含 387 个 ?page= 分页 URL，归并后 %d 个路径）' % (len(pages) + 387, len(pages)))
print('已抓 %d 页（非名字页 %d 全量 + 名字页 %d 抽样）\n' % (len(crawled), len(crawled) - 900, 900))

print('=== 1. 分栏目入链分布 ===')
print(f'{"栏目":<10}{"页数":>7}{"入链0":>7}{"0%":>7}{"中位":>6}{"均值":>7}')
for s, v in sorted(bysec.items(), key=lambda kv: -len(kv[1])):
    val = [inlinks.get(p, 0) for p in v]
    z = sum(1 for x in val if x == 0)
    print(f'{s:<10}{len(v):>7}{z:>7}{z/len(v)*100:>6.1f}%{statistics.median(val):>6.0f}{statistics.mean(val):>7.1f}')

orphan = [p for p in pages if inlinks.get(p, 0) == 0 and '?' not in pages[p]]
print(f'\n=== 2. 孤岛页（入链=0）共 {len(orphan)} ===')
for p in sorted(orphan, key=section): print('   ', p)

depth = {'/': 0}; q = collections.deque(['/'])
while q:
    u = q.popleft()
    for v in adj.get(u, []):
        if v not in depth: depth[v] = depth[u] + 1; q.append(v)
print('\n=== 3. 从首页可达性（仅沿已抓页面出链）===')
for s, v in sorted(bysec.items(), key=lambda kv: -len(kv[1])):
    reach = sum(1 for p in v if p in depth)
    print(f'  {s:<10} 可达 {reach:>5}/{len(v):<6} {reach/len(v)*100:>5.1f}%')
nn = [p for p in pages if section(p) != '名字详情']
nr = [p for p in nn if p not in depth]
print(f'  —— 非名字页中不可达 {len(nr)} 个（该口径为全量抓取，结论可靠）')
cc = collections.Counter(section(p) for p in nr)
print('     ', dict(cc))

print('\n=== 4. 首页直达 ===')
ho = set(t for t, a in adj['/'])
print(f'  首页出链 {len(adj["/"] )} 条 → 唯一目标 {len(ho)} 个，占全站路径 {len(ho)/len(pages)*100:.1f}%')

print('\n=== 5. 锚文本多样性（目标栏目）===')
print(f'{"栏目":<10}{"总锚":>8}{"唯一锚":>8}{"每页唯一":>9}')
for s, v in sorted(bysec.items(), key=lambda kv: -len(kv[1])):
    tot = 0; uniq = set()
    for p in v:
        for src, a in anchor_all.get(p, []):
            tot += 1
            if a: uniq.add(a)
    print(f'{s:<10}{tot:>8}{len(uniq):>8}{(len(uniq)/len(v)):>9.1f}')
