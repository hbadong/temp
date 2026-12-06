import re, random, urllib.request, concurrent.futures, sys
from urllib.parse import urlparse

s = open('public/sitemap.xml', encoding='utf-8').read()
urls = re.findall(r'<loc>(.*?)</loc>', s)
paths = [urlparse(u).path or '/' for u in urls]
random.seed(42)
sample = random.sample(paths, min(300, len(paths)))

def fetch(p):
    try:
        req = urllib.request.Request('http://127.0.0.1:8080' + p, headers={'User-Agent': 'audit'})
        with urllib.request.urlopen(req, timeout=25) as r:
            return p, r.status, r.read().decode('utf-8', 'ignore')
    except Exception as e:
        return p, 0, ''

def get(pat, h, flags=re.S):
    m = re.search(pat, h, flags)
    return m.group(1).strip() if m else ''

titles, descs, h1s, no_canon, no_ld, bad_status = {}, {}, {}, [], [], []
missing_desc = 0
with concurrent.futures.ThreadPoolExecutor(max_workers=8) as ex:
    for p, st, h in ex.map(fetch, sample):
        if st != 200:
            bad_status.append((p, st)); continue
        t = get(r'<title>(.*?)</title>', h)
        d = get(r'<meta name="description" content="(.*?)"', h)
        h1 = get(r'<h1[^>]*>(.*?)</h1>', h)
        titles.setdefault(t, []).append(p)
        if d: descs.setdefault(d, []).append(p)
        else: missing_desc += 1
        h1s.setdefault(h1, []).append(p)
        if 'rel="canonical"' not in h: no_canon.append(p)
        if 'application/ld+json' not in h: no_ld.append(p)

print(f'抽样 {len(sample)} 条，非 200: {len(bad_status)} {bad_status[:5]}')
print(f'title 唯一: {len(titles)}/{len(sample)}；重复组: {sum(1 for v in titles.values() if len(v)>1)}')
dups = [(k[:60], len(v), v[0]) for k, v in titles.items() if len(v) > 1][:5]
for d in dups: print('   重复 title:', d)
print(f'description 缺失: {missing_desc}；唯一: {len(descs)}；重复组: {sum(1 for v in descs.values() if len(v)>1)}')
dd = [(k[:50], len(v), v[0]) for k, v in descs.items() if len(v) > 1][:5]
for d in dd: print('   重复 desc:', d)
print(f'H1 唯一: {len(h1s)}/{len(sample)}；重复组: {sum(1 for v in h1s.values() if len(v)>1)}')
hd = [(k[:40], len(v), v[0]) for k, v in h1s.items() if len(v) > 1][:5]
for d in hd: print('   重复 H1:', d)
print(f'缺 canonical: {len(no_canon)}；缺 JSON-LD: {len(no_ld)}')
lens = [len(k) for k in titles if k]
if lens:
    print(f'title 长度: min={min(lens)} max={max(lens)} 超 60 字的: {sum(1 for x in lens if x>60)} 少于 15 的: {sum(1 for x in lens if x<15)}')
