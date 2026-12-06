<?php
/**
 * 单独重新生成 public/sitemap.xml（构建期产物）。
 *
 * 用法：
 *   php bin/gen_sitemap.php
 *   php bin/gen_sitemap.php --base-url=https://example.com
 *
 * 内容变化时本来就会由 gen_seo / build_data / install 顺带生成；
 * 这个脚本用于只改了 sitemap 生成逻辑、或换了 base_url 时单独刷新。
 *
 * --base-url 只影响本次生成，不写回 .env；用于部署前在没有 .env 的环境里先验证产物。
 */
$baseUrl = '';
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--base-url=(.+)$/', (string) $a, $m)) {
        $baseUrl = rtrim(trim($m[1]), '/');
    }
}
if ($baseUrl !== '') {
    if (!preg_match('#^https?://#', $baseUrl)) {
        fwrite(STDERR, "--base-url 必须以 http:// 或 https:// 开头\n");
        exit(2);
    }
    // 必须在 bootstrap 之前注入：Config 首次读取时就把 QM_BASE_URL 固化了
    putenv('QM_BASE_URL=' . $baseUrl);
    $_ENV['QM_BASE_URL'] = $baseUrl;
}

require __DIR__ . '/../app/bootstrap.php';

$r = SitemapController::write();
if (!$r['ok']) {
    fwrite(STDERR, "sitemap 未生成：{$r['reason']}\n");
    exit(1);
}
echo "sitemap 已生成：{$r['urls']} 条 URL，{$r['bytes']} 字节 → {$r['file']}\n";
