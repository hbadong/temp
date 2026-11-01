<?php
/**
 * 预生成 SEO 名字详情页数据（qm_name）。
 * 用法：php bin/gen_seo.php [每个姓氏生成数]
 * 说明：这是站内内容矩阵的种子，规模与用字数量直接相关；
 *       字库扩充后重跑即可增加页面量。
 */
require __DIR__ . '/../app/bootstrap.php';

$per = max(1, (int) ($argv[1] ?? 10));

$surnames = [
    '李', '王', '张', '刘', '陈', '杨', '黄', '赵', '周', '吴',
    '徐', '孙', '马', '朱', '胡', '郭', '何', '高', '林', '罗',
    '郑', '梁', '谢', '宋', '唐', '许', '韩', '冯', '邓', '曹',
    '彭', '曾', '田', '董', '袁', '潘', '蒋', '蔡', '余', '杜',
    '叶', '程', '苏', '魏', '吕', '丁', '任', '沈', '姚', '卢',
    '姜', '崔', '钟', '谭', '陆', '汪', '范', '金', '石', '廖',
];

$now = date('Y-m-d H:i:s');
$inserted = 0;
$skipped = 0;

foreach ($surnames as $surname) {
    foreach ([['m', 1], ['f', 0]] as [$sexKey, $sexVal]) {
        // 以固定生日保证结果可复现（不随运行时间变化）
        $bazi = Bazi::compute('2024-05-20 10:00');
        $names = NameGenerator::generate([
            'surname' => $surname,
            'sex'     => $sexKey,
            'bazi'    => $bazi,
            'length'  => 2,
            'limit'   => $per,
        ]);
        foreach ($names as $n) {
            $full = $surname . $n['name'];
            if (Db::value('SELECT id FROM qm_name WHERE name = ?', [$full])) {
                $skipped++;
                continue;
            }
            $content = $n['summary'] . "\n\n综合评分 {$n['score']} 分，五行组合为"
                . $n['wuxing'] . "。各维度得分：";
            $parts = [];
            foreach ($n['dims'] as $k => $d) {
                $parts[] = $k . ' ' . ($d['score'] === null ? '未计算' : $d['score']);
            }
            $content .= implode('，', $parts) . "。\n\n"
                . "评分依据：本页分数由站内规则模型计算得出，属民俗文化参考，不构成命理结论。";
            Db::insert('qm_name', [
                'name'       => $full,
                'surname'    => $surname,
                'pinyin'     => $n['pinyin'],
                'gender'     => $sexKey,
                'wuxing'     => $n['wuxing'],
                'score'      => $n['score'],
                'summary'    => $n['summary'],
                'content'    => $content,
                'views'      => 0,
                'created_at' => $now,
            ]);
            $inserted++;
        }
    }
}

echo "名字页生成完成：新增 {$inserted} 条，已存在跳过 {$skipped} 条\n";
echo "当前 qm_name 总数：" . Db::value('SELECT COUNT(*) FROM qm_name') . "\n";
