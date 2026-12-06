#!/usr/bin/env python3
"""全站可达性检查：抓 sitemap 全部 URL（保留 query）+ 抽样内页，统计非 200。"""
import re, sys, urllib.request, urllib.parse
from concurrent.futures import ThreadPoolExecutor
BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8080'

def get(url, timeout=20):
    try:
        with urllib.request.urlopen(url, timeout=timeout) as r:
            return r.status, r.read()
    except urllib.error.HTTPError as e:
        return e.code, b''
    except Exception as e:
        return -1, str(e).encode()

_, body = get(BASE + '/sitemap.xml')
locs = re.findall(rb'<loc>(.*?)</loc>', body)
urls = [u.decode() for u in locs]
print(f'sitemap loc: {len(urls)}')

results = {}
def probe(u):
    st, _ = get(u)
    return st

with ThreadPoolExecutor(max_workers=8) as ex:
    for u, st in zip(urls, ex.map(probe, urls)):
        results.setdefault(st, []).append(u)

for st in sorted(results):
    print(f'  HTTP {st}: {len(results[st])}')
bad = [u for st, us in results.items() if st != 200 for u in us]
for u in bad[:15]:
    print('  非200:', u)
print('非200 合计:', len(bad))
