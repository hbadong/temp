#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""内链拓扑复测 v2：保留 query（分页页计入），评估修复后可达性。"""
import json, sqlite3, urllib.parse, collections, statistics, os

def norm(p):
    p = urllib.parse.unquote(p).split('#')[0]
    if not p.startswith('/'): p = '/' + p
    path, _, q = p.partition('?')
    if len(path) > 1 and not path.endswith('/') and '.' not in path.split('/')[-1]:
        path += '/'
    return path + ('?' + q if q else '')

def base(p):  # 去掉 query 的路径，用于栏目归类
    return p.partition('?')[0]

def section(p):
    p = base(p)
    if p == '/': return '首页'
    parts = [x for x in p.strip('/').split('/') if x]
    seg = parts[0]
    if seg == 'mingzi': return '名字列表' if len(parts) == 1 else '名字详情'
    if seg == 'xingshi': return '姓氏索引' if len(parts) == 1 else ('姓氏页' if len(parts) == 2 else '姓氏分面')
    if seg == 'zi': return '单字页'
    if seg == 'zidian': return '字库首页' if len(parts) == 1 else '字库分面'
    return seg

rows = [json.loads(l) for l in open(os.environ.get('QM_EDGES', 'data/edges2.jsonl'), encoding='utf-8')]
pages = {}
for r in rows: pages[norm(r['p'])] = r['p']
c = sqlite3.connect('file:storage/qiming.sqlite?mode=ro', uri=True)
for (i,) in c.execute('SELECT id FROM qm_name ORDER BY id'):
    pages.setdefault(f'/mingzi/{i}/', f'/mingzi/{i}/')
crawled = set(norm(r['p']) for r in rows)

inl = collections.Counter(); adj = {}
for r in rows:
    src = norm(r['p']); tg = collections.OrderedDict()
    for t, a in r['links']:
        t = norm(t)
        if t != src: tg.setdefault(t, a)
    adj[src] = list(tg)
    for t in tg: inl[t] += 1

bysec = collections.defaultdict(list)
for p in pages: bysec[section(p)].append(p)
print('URL 全集 %d 个（含分页 URL）；已抓 %d 页' % (len(pages), len(crawled)))

depth = {'/': 0}; q = collections.deque(['/'])
while q:
    u = q.popleft()
    for v in adj.get(u, []):
        if v not in depth: depth[v] = depth[u] + 1; q.append(v)

print('\n=== 分栏目：页数 / 入链0 / 首页不可达 ===')
print(f'{"栏目":<10}{"页数":>7}{"入链0":>7}{"不可达":>8}{"中位入链":>9}')
tot_unreach = 0
for s, v in sorted(bysec.items(), key=lambda kv: -len(kv[1])):
    val = [inl.get(p, 0) for p in v]
    z = sum(1 for x in val if x == 0)
    un = sum(1 for p in v if p not in depth)
    if s != '名字详情': tot_unreach += un
    print(f'{s:<10}{len(v):>7}{z:>7}{un:>8}{statistics.median(val):>9.0f}')
print(f'\n非名字页中首页不可达合计 {tot_unreach} 个')

nn = [p for p in pages if section(p) != '名字详情' and p not in depth]
if nn:
    print('剩余不可达明细:', collections.Counter(section(p) for p in nn).most_common())
    for p in nn[:20]: print('   ', p)
else:
    print('✓ 非名字页全部可从首页走到')

orph = [p for p in pages if inl.get(p, 0) == 0]
print(f'\n入链=0 的页 {len(orph)} 个')
for p in sorted(orph)[:20]: print('   ', p)
print(f'\n首页出链 {len(adj["/"] )} 条，唯一目标 {len(set(adj["/"]))} 个')
