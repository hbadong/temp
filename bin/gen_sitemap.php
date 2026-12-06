<?php
/**
 * 单独重新生成 public/sitemap.xml（构建期产物）。
 * 用法：php bin/gen_sitemap.php
 *
 * 内容变化时本来就会由 gen_seo / build_data / install 顺带生成；
 * 这个脚本用于只改了 sitemap 生成逻辑、或换了 base_url 时单独刷新。
 */
require __DIR__ . '/../app/bootstrap.php';

$r = SitemapController::write();
if (!$r['ok']) {
    fwrite(STDERR, "sitemap 未生成：{$r['reason']}\n");
    exit(1);
}
echo "sitemap 已生成：{$r['urls']} 条 URL，{$r['bytes']} 字节 → {$r['file']}\n";
