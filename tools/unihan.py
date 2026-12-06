# -*- coding: utf-8 -*-
"""从 Unihan 提取字形数据，并用现有字库反向校验可靠性。"""
import re, json, io, os

DIR = os.path.join(os.path.dirname(__file__), 'unihan')

def load():
    want = {'kTotalStrokes', 'kMandarin', 'kRSUnicode', 'kDefinition'}
    data = {}
    for fn in ('Unihan_IRGSources.txt', 'Unihan_Readings.txt'):
        with io.open(os.path.join(DIR, fn), encoding='utf-8', errors='replace') as f:
            for line in f:
                if line.startswith('#') or not line.strip():
                    continue
                parts = line.rstrip('\n').split('\t')
                if len(parts) < 3:
                    continue
                cp, field, val = parts[0], parts[1], parts[2]
                if field not in want:
                    continue
                ch = chr(int(cp[2:], 16))
                data.setdefault(ch, {})[field] = val
    return data

def norm_pinyin(p):
    """去掉声调符号，转成项目里用的带调拼音写法（项目 TSV 用带调）。"""
    return p

def radical_char(n):
    """康熙部首号 -> 部首字（U+2F00 起连续排列）"""
    return chr(0x2F00 + n - 1)

if __name__ == '__main__':
    d = load()
    print('Unihan 收录字符数:', len(d))
    # 校验：拿现有 TSV 的 298 字比对
    tsv = io.open('../bin/build_data.php', encoding='utf-8').read()
    body = tsv.split("<<<'TSV'", 1)[1].split('TSV;', 1)[0]
    same_py = diff_py = same_st = diff_st = miss = 0
    bad = []
    for line in body.strip().split('\n'):
        parts = line.strip().split('|')
        if len(parts) < 6:
            continue
        ch, py, st, rad, g, mean = parts[:6]
        u = d.get(ch)
        if not u:
            miss += 1; continue
        um = u.get('kMandarin', '')
        if um and um.split()[0] == py:
            same_py += 1
        else:
            diff_py += 1
            if len(bad) < 12: bad.append(('拼音', ch, py, um))
        us = u.get('kTotalStrokes', '')
        if us and us.split()[0] == st:
            same_st += 1
        else:
            diff_st += 1
            if len(bad) < 24: bad.append(('笔画', ch, st, us))
    print('拼音 一致 %d / 不一致 %d ; 笔画 一致 %d / 不一致 %d ; Unihan 未收 %d'
          % (same_py, diff_py, same_st, diff_st, miss))
    for b in bad: print('  ', b)
