<?php
/**
 * 预生成 SEO 名字详情页数据（qm_name）。
 * 用法：php bin/gen_seo.php [每组合生成数] [missing] [候选池上限]
 *
 * 第二个参数传 missing 时，只处理名下还没有任何名字的姓氏——补录阶段用，
 * 避免把已完成的姓氏重新算一遍（每个组合要跑一次完整生成，代价不小）。
 * 第三个参数控制候选池上限，池越大名字越好但耗时按平方增长。
 *
 * 内容矩阵维度：姓氏 × 性别 × 典型八字。生日取固定值以保证结果可复现（不随运行时间变化），
 * 但同一姓氏下会覆盖多个不同命局，避免所有页面共用同一套维度分数。
 */
require __DIR__ . '/../app/bootstrap.php';

$per = max(1, (int) ($argv[1] ?? 8));
$onlyMissing = ($argv[2] ?? '') === 'missing';
$poolCap = max(60, min(200, (int) ($argv[3] ?? 140)));

/** 姓氏优先取站内姓氏表，取不到时回落到内置常见姓 */
$surnames = array_column(Db::all('SELECT surname FROM qm_surname ORDER BY id'), 'surname');
if (!$surnames) {
    $surnames = ['李', '王', '张', '刘', '陈', '杨', '黄', '赵', '周', '吴'];
}

/** 典型命局样本：覆盖不同季节与时辰，让各页维度分数天然有差异 */
$samples = [
    '2023-02-14 08:00',
    '2023-06-01 14:00',
    '2024-01-05 06:00',
    '2024-05-20 10:00',
    '2024-09-18 20:00',
    '2025-03-08 12:00',
];

$now = date('Y-m-d H:i:s');
$inserted = 0;
$skipped = 0;

foreach ($surnames as $surname) {
    if ($onlyMissing
        && (int) Db::value('SELECT COUNT(*) FROM qm_name WHERE surname = ?', [$surname]) > 0) {
        continue;
    }
    foreach ([['m', 1], ['f', 0]] as [$sexKey, $sexVal]) {
        foreach ($samples as $birth) {
            $bazi = Bazi::compute($birth);
            $names = NameGenerator::generate([
                'surname' => $surname,
                'sex'     => $sexKey,
                'bazi'    => $bazi,
                'length'  => 2,
                'limit'   => $per,
                'pool_cap' => $poolCap,
            ]);
            foreach ($names as $n) {
                $full = $surname . $n['name'];
                if (Db::value('SELECT id FROM qm_name WHERE name = ?', [$full])) {
                    $skipped++;
                    continue;
                }

                // ---- 差异化正文：字义溯源段 / 维度解释段 / 使用建议段 ----
                $seg1 = $n['summary'];

                $seg2 = '逐维说明：';
                $expl = [];
                foreach ($n['dims'] as $k => $d) {
                    if ($d['score'] === null) {
                        $expl[] = $k . '因数据缺失未参与计分';
                        continue;
                    }
                    $expl[] = $k . '得 ' . $d['score'] . ' 分（' . $d['note'] . '）';
                }
                $seg2 .= implode('；', $expl) . '。';

                $seg3 = '综合 ' . $n['score'] . ' 分，其中命理分（五行 · 五格 · 生肖）'
                    . (int) $n['metaphysics'] . ' 分，文化分（音韵 · 字义 · 字形）'
                    . (int) $n['culture'] . ' 分。命理部分属民俗文化参考，不构成命理结论；'
                    . '文化部分（读音是否顺口、字义是否正向、字形是否匀称）是可以自行判断的。';

                $content = $seg1 . "\n\n" . $seg2 . "\n\n" . $seg3;

                Db::insert('qm_name', [
                    'name'       => $full,
                    'surname'    => $surname,
                    'pinyin'     => $n['pinyin'],
                    'gender'     => $sexKey,
                    'wuxing'     => $n['wuxing'],
                    'score'      => $n['score'],
                    'culture'    => $n['culture'],
                    'metaphysics' => $n['metaphysics'],
                    'tags'       => implode(',', $n['tags']),
                    'summary'    => $n['summary'],
                    'content'    => $content,
                    'views'      => 0,
                    'created_at' => $now,
                ]);
                $inserted++;
            }
        }
    }
}

echo "名字页生成完成：新增 {$inserted} 条，已存在跳过 {$skipped} 条\n";
echo "页面缓存已清空 " . PageCache::flush() . " 个文件\n";
$sm = SitemapController::write();
echo $sm['ok']
    ? "sitemap 已重新生成：{$sm['urls']} 条 URL，{$sm['bytes']} 字节\n"
    : "sitemap 未生成：{$sm['reason']}\n";

echo "当前 qm_name 总数：" . Db::value('SELECT COUNT(*) FROM qm_name') . "\n";
