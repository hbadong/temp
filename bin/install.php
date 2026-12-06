<?php
/**
 * 安装脚本：建表 + 导入种子数据 + 创建后台账号 + 预生成 SEO 页面。
 * 用法：php bin/install.php [--force] [--refresh-articles] [--user=xxx] [--pass=xxx]
 *   --force             清空已有表后重建（危险，仅用于开发环境）
 *   --refresh-articles  用 data/articles.json 刷新已有文章的正文
 *   --user / --pass     指定后台账号（缺省 admin / qiming@2026）
 *
 * 建表与播种逻辑在 app/Engine/Installer.php，与 Web 安装向导共用同一套实现，
 * 避免两处各写一套建表语句后随迭代逐渐不一致。
 */
require __DIR__ . '/../app/bootstrap.php';

$root = dirname(__DIR__);
$args = $argv ?? [];
$force = in_array('--force', $args, true);
$refreshArticles = in_array('--refresh-articles', $args, true);
$user = 'admin';
$pass = 'qiming@2026';
foreach ($args as $a) {
    if (str_starts_with($a, '--user=')) { $user = substr($a, 7); }
    if (str_starts_with($a, '--pass=')) { $pass = substr($a, 7); }
}

$driver = Config::get('db.driver');
echo "驱动: {$driver}\n";
if ($driver === 'sqlite') {
    echo "提示：当前是 SQLite（只建议本地开发验证用）；生产环境请设 QM_DB_DRIVER=mysql。\n";
}

$pdo = Db::pdo();

if ($force) {
    echo "清空既有表...\n";
    foreach (array_reverse(Installer::tables()) as $t) {
        try { $pdo->exec("DROP TABLE IF EXISTS {$t}"); } catch (Throwable $e) {}
    }
}

Installer::createTables($pdo, $driver, $root);
$mig = Installer::migrateColumns($pdo, $driver);
echo "建表完成" . ($mig['added'] > 0 ? "（补列 {$mig['added']} 个）" : "") . "\n";
foreach ($mig['failed'] as $f) {
    echo "  [警告] 补列失败 {$f}\n";
}

$idx = Installer::ensureIndexes($pdo, $driver);
echo "索引就绪" . ($idx['added'] > 0 ? "（新建 {$idx['added']} 个）" : "")
   . ($idx['rebuilt'] ? "（重建 " . implode(',', $idx['rebuilt']) . "）" : "")
   . ($idx['dropped'] ? "（清理废弃 " . count($idx['dropped']) . " 个）" : "") . "\n";
foreach ($idx['failed'] as $f) {
    echo "  [警告] 建索引失败 {$f}\n";
}

echo "字库导入: " . Installer::seedChars($pdo, $root) . " 字\n";
echo "姓氏笔画导入: " . Installer::seedSurnames($pdo, $root) . " 条\n";
echo "诗词出处导入: " . Installer::seedPoems($pdo, $root) . " 条\n";

$art = Installer::seedArticles($pdo, $root, $refreshArticles);
if ($art['total'] === 0) {
    echo "知识文章: 未找到 data/articles.json，跳过\n";
} else {
    echo "知识文章: 新增 {$art['added']} 篇"
        . ($refreshArticles ? "，刷新 {$art['updated']} 篇" : "")
        . "（data/articles.json 共 {$art['total']} 篇）\n";
    if (!$refreshArticles) {
        echo "  提示：库中已存在的文章不会自动改正文；articles.json 内容有更新时加 --refresh-articles 重跑。\n";
    }
}

if (Installer::createAdmin($pdo, $user, $pass)) {
    echo "后台账号已创建: {$user} / {$pass}（请登录后立即修改）\n";
} else {
    echo "后台账号已存在，跳过\n";
}

echo "\n安装完成。\n";
// 建表/播种可能改了内容，页面缓存整体失效
echo "页面缓存已清空 " . PageCache::flush() . " 个文件\n";
$sm = SitemapController::write();
echo $sm['ok']
    ? "sitemap 已重新生成：{$sm['urls']} 条 URL，{$sm['bytes']} 字节\n"
    : "sitemap 未生成：{$sm['reason']}\n";
