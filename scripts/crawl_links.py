#!/usr/bin/env python3
"""内链拓扑抓取：全量抓非名字页 + 抽样抓名字页，落盘边表。"""
import urllib.request, urllib.parse, re, random, json, sys, time, os
from concurrent.futures import ThreadPoolExecutor
B = "http://127.0.0.1:8080"
OUT = "data/edges.jsonl"

def fetch(p):
    u = B + urllib.parse.quote(p, safe='/%?=&')
    for _ in range(2):
        try:
            r = urllib.request.urlopen(u, timeout=60)
            return r.status, r.read().decode('utf-8', 'ignore')
        except urllib.error.HTTPError as e:
            return e.code, ''
        except Exception:
            time.sleep(0.5)
    return 0, ''

def parse(path, html):
    """返回 (内链目标路径集合, [(目标, 锚文本)])"""
    links = []
    for h, inner in re.findall(r'<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>', html, re.S | re.I):
        if h.startswith(('javascript:', '#', 'mailto:', 'tel:', 'http://', 'https://')):
            continue
        tgt = urllib.parse.urlparse(urllib.parse.urljoin(path, h)).path
        if not tgt.startswith('/'):
            continue
        if tgt == path:      # 自指不算入链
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
    sample_mingzi = random.sample(mingzi, min(900, len(mingzi)))
    targets = others + sample_mingzi
    print(f"总 URL {len(paths)}；非名字页 {len(others)} 全抓；名字页抽 {len(sample_mingzi)}", flush=True)

    done = 0
    t0 = time.time()
    with open(OUT, 'w', encoding='utf-8') as f, ThreadPoolExecutor(max_workers=8) as ex:
        for path, (st, html) in zip(targets, ex.map(lambda p: fetch(p), targets)):
            done += 1
            if st == 200 and html:
                links = parse(path, html)
                f.write(json.dumps({'p': path, 'status': st, 'links': links}, ensure_ascii=False) + '\n')
            else:
                f.write(json.dumps({'p': path, 'status': st, 'links': []}, ensure_ascii=False) + '\n')
            if done % 200 == 0:
                f.flush()
                el = time.time() - t0
                print(f"  {done}/{len(targets)}  {el:.0f}s  {done/el:.1f} 页/秒  预计剩余 {(len(targets)-done)/(done/el)/60:.1f} 分", flush=True)
    print(f"完成：{done} 页，用时 {(time.time()-t0)/60:.1f} 分", flush=True)

if __name__ == '__main__':
    main()
