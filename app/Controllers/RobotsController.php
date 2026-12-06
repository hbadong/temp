<?php
/** 动态 robots.txt：Sitemap 必须是绝对 URL，故不能再用静态文件 */
final class RobotsController
{
    public function txt(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        $base = rtrim(app('base_url', ''), '/');
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        echo "User-agent: *\n";
        echo "Allow: /\n";
        foreach (['/admin/', '/api/', '/jieguo/', '/pay/', '/search/', '/go/'] as $d) {
            echo 'Disallow: ' . $d . "\n";
        }
        echo "\nSitemap: " . $base . "/sitemap.xml\n";
    }
}
