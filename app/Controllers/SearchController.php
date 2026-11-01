<?php
/** 站内搜索：字 / 拼音 / 释义，并记录关键词用于后台长尾分析 */
final class SearchController
{
    public function index(): void
    {
        $kw = mb_substr(get_param('k'), 0, 32);
        $chars = [];
        $articles = [];
        if ($kw !== '') {
            $like = '%' . $kw . '%';
            $chars = Db::all(
                "SELECT `char`, pinyin, wuxing, strokes, meaning FROM qm_char
                 WHERE status = 1 AND (`char` = ? OR pinyin LIKE ? OR meaning LIKE ?) LIMIT 30",
                [$kw, $like, $like]
            );
            $articles = Db::all(
                'SELECT slug, title, summary FROM qm_article WHERE status = 1 AND (title LIKE ? OR summary LIKE ?) LIMIT 10',
                [$like, $like]
            );
            if ($kw !== '') {
                Db::insert('qm_search_log', [
                    'keyword' => $kw, 'ip' => client_ip(), 'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }
        view('search/index', [
            'title'    => ($kw !== '' ? $kw . ' 的搜索结果 · ' : '搜索 · ') . app('name'),
            'robots'   => 'noindex,follow',
            'kw'       => $kw,
            'chars'    => $chars,
            'articles' => $articles,
        ]);
    }
}
