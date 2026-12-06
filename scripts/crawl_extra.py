#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""补抓：站点里被链接到、但不在 sitemap 的 URL（如分页索引 /zhishi/?p=2）。"""
import urllib.request, urllib.parse, re, json, time, os, collections
from concurrent.futures import ThreadPoolExecutor
B = os.environ.get('QM_BASE', 'http://127.0.0.1:8081')
SRC = 'data/edges2.jsonl'; OUT = 'data/edges2.jsonl'
def norm(p):
    p = urllib.parse.unquote(p).split('#')[0]
    if not p.startswith('/'): p = '/' + p
    path, _, q = p.partition('?')
    if len(path) > 1 and not path.endswith('/') and '.' not in path.split('/')[-1]: path += '/'
    return path + ('?' + q if q else '')
rows = [json.loads(l) for l in open(SRC, encoding='utf-8')]
have = set(norm(r['p']) for r in rows)
tgts = set()
for r in rows:
    for t, a in r['links']: tgts.add(norm(t))
miss = sorted(t for t in tgts if t not in have and not t.startswith('/sitemap'))
print('已抓', len(have), '；被链接但未抓', len(miss))
def fetch(p):
    u = B + urllib.parse.quote(p, safe='/%?=&')
    try:
        r = urllib.request.urlopen(u, timeout=60); return r.status, r.read().decode('utf-8', 'ignore')
    except urllib.error.HTTPError as e: return e.code, ''
    except Exception: return 0, ''
def parse(path, html):
    out = []
    for h, inner in re.findall(r'<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>', html, re.S | re.I):
        if h.startswith(('javascript:', '#', 'mailto:', 'tel:', 'http://', 'https://')): continue
        u = urllib.parse.urlparse(urllib.parse.urljoin(path, h))
        tgt = u.path + (('?' + u.query) if u.query else '')
        if not tgt.startswith('/') or tgt == path: continue
        out.append((tgt, re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', '', inner)).strip()))
    return out
with open(OUT, 'a', encoding='utf-8') as f, ThreadPoolExecutor(max_workers=8) as ex:
    for p, (st, html) in zip(miss, ex.map(fetch, miss)):
        f.write(json.dumps({'p': p, 'status': st, 'links': parse(p, html) if st == 200 and html else []}, ensure_ascii=False) + '\n')
print('补抓完成，共', len(miss), '页')
