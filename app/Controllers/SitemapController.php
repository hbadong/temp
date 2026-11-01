<?php
/** 动态 sitemap.xml：覆盖静态栏目、字库、名字页与文章 */
final class SitemapController
{
    public function xml(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $base = rtrim(app('base_url', ''), '/');
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $urls = [];
        foreach (['', 'qiming/baobao/', 'qiming/bazi/', 'qiming/zhouyi/', 'ceshi/xingming/', 'zhishi/', 'search/'] as $p) {
            $urls[] = ['loc' => $base . '/' . $p, 'priority' => $p === '' ? '1.0' : '0.8'];
        }
        foreach (Db::all('SELECT `char` FROM qm_char WHERE status = 1') as $r) {
            $urls[] = ['loc' => $base . '/zi/' . rawurlencode($r['char']) . '/', 'priority' => '0.6'];
        }
        foreach (Db::all('SELECT id FROM qm_name ORDER BY id LIMIT 5000') as $r) {
            $urls[] = ['loc' => $base . '/mingzi/' . $r['id'] . '/', 'priority' => '0.7'];
        }
        foreach (Db::all('SELECT slug FROM qm_article WHERE status = 1') as $r) {
            $urls[] = ['loc' => $base . '/zhishi/' . rawurlencode($r['slug']) . '/', 'priority' => '0.6'];
        }
        echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
        foreach ($urls as $u) {
            echo "  <url><loc>", htmlspecialchars($u['loc'], ENT_XML1), "</loc><priority>", $u['priority'], "</priority></url>\n";
        }
        echo '</urlset>';
    }
}
