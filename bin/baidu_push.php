<?php
/**
 * 百度普通收录主动推送。
 *
 * 用法：
 *   php bin/baidu_push.php                 推送 sitemap 里的全部 URL（按 1000 条分批）
 *   php bin/baidu_push.php --dry-run       只统计条数，不请求接口
 *   php bin/baidu_push.php --limit=500     只推最后 500 条（sitemap 新页在后）
 *   php bin/baidu_push.php --url=/zi/萱/    推单个路径，自动补全为绝对地址
 */
require __DIR__ . '/../app/bootstrap.php';

$dry = false;
$limit = 0;
$single = '';
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $dry = true;
    } elseif (str_starts_with($arg, '--limit=')) {
        $limit = (int) substr($arg, 8);
    } elseif (str_starts_with($arg, '--url=')) {
        $single = substr($arg, 6);
    }
}

$ready = BaiduPush::ready();
$site = $ready['site'] !== '' ? $ready['site'] : rtrim((string) app('base_url'), '/');

if (!$dry && !$ready['ok']) {
    fwrite(STDERR, "推送条件不满足：\n");
    foreach ($ready['items'] as $it) {
        if (!$it['ok']) {
            fwrite(STDERR, '  - ' . $it['label'] . '：' . $it['note'] . "\n");
        }
    }
    exit(1);
}

if ($single !== '') {
    $urls = [str_starts_with($single, 'http') ? $single : rtrim($site, '/') . '/' . ltrim($single, '/')];
} else {
    $urls = BaiduPush::urlsFromSitemap();
    if ($limit > 0) {
        $urls = array_slice($urls, -$limit);
    }
}

if (!$urls) {
    fwrite(STDERR, "没有找到可推送的 URL（public/sitemap.xml 是否已生成？）\n");
    exit(1);
}

echo '站点：' . ($site !== '' ? $site : '未配置 QM_BASE_URL') . "\n";
echo '待推送：' . count($urls) . " 条\n";

if ($dry) {
    echo "（--dry-run，未请求百度接口）\n";
    exit(0);
}

$r = BaiduPush::pushAll($urls, function (int $sent, array $res): void {
    echo '  已推 ' . $sent . ' 条 → ' . $res['message'] . "\n";
});

echo "\n结果：成功 " . $r['success'] . ' / 提交 ' . $r['sent'] . ' 条，分 ' . $r['batches'] . " 批\n";
if ($r['remain'] !== null) {
    echo '剩余配额：' . $r['remain'] . "\n";
}
foreach ($r['errors'] as $e) {
    echo '  问题：' . $e . "\n";
}
exit($r['ok'] ? 0 : 1);
