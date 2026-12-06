#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""内链拓扑抓取 v2：保留 URL query（分页 ?p=/?page= 不再被吞掉），全量抓非名字页 + 抽样名字页。"""
import urllib.request, urllib.parse, re, random, json, time, os, sys
from concurrent.futures import ThreadPoolExecutor
B = os.environ.get('QM_BASE', 'http://127.0.0.1:8080')
OUT = os.environ.get('QM_OUT', 'data/edges2.jsonl')
N_MINGZI = int(os.environ.get('QM_MINGZI', '900'))

def fetch(p):
    u = B + urllib.parse.quote(p, safe='/%?=&')
    for _ in range(2):
        try:
            r = urllib.request.urlopen(u, timeout=60)
            return r.status, r.read().decode('utf-8', 'ignore')
        except urllib.error.HTTPError as e:
            return e.code, ''
        except Exception:
            time.sleep(0.3)
    return 0, ''

def parse(path, html):
    """返回 [(目标路径(含 query), 锚文本)]"""
    links = []
    for h, inner in re.findall(r'<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>', html, re.S | re.I):
        if h.startswith(('javascript:', '#', 'mailto:', 'tel:', 'http://', 'https://')):
            continue
        u = urllib.parse.urlparse(urllib.parse.urljoin(path, h))
        tgt = u.path
        if u.query:
            tgt += '?' + u.query
        if not tgt.startswith('/') or tgt == path:
            continue
        anchor = re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', '', inner)).strip()
        links.append((tgt, anchor))
    return links

def main():
    sm = urllib.request.urlopen(B + "/sitemap.xml", timeout=60).read().decode()
    paths = ['/' + l.split('://', 1)[-1].split('/', 1)[-1] for l in re.findall(r'<loc>(.*?)</loc>', sm)]
    paths = sorted(set(paths))
    mingzi = [p for p in paths if p.startswith('/mingzi/') and p.rstrip('/') != '/mingzi']
    others = [p for p in paths if p not in set(mingzi)]
    random.seed(42)
    sample = random.sample(mingzi, min(N_MINGZI, len(mingzi)))
    targets = others + sample
    print(f"总 URL {len(paths)}；非名字页 {len(others)} 全抓；名字页抽 {len(sample)}", flush=True)
    done = 0; t0 = time.time()
    with open(OUT, 'w', encoding='utf-8') as f, ThreadPoolExecutor(max_workers=8) as ex:
        for path, (st, html) in zip(targets, ex.map(fetch, targets)):
            done += 1
            links = parse(path, html) if (st == 200 and html) else []
            f.write(json.dumps({'p': path, 'status': st, 'links': links}, ensure_ascii=False) + '\n')
            if done % 500 == 0:
                f.flush(); el = time.time() - t0
                print(f"  {done}/{len(targets)}  {el:.0f}s  {done/el:.1f} 页/秒", flush=True)
    print(f"完成：{done} 页，用时 {(time.time()-t0)/60:.1f} 分", flush=True)

if __name__ == '__main__':
    main()
