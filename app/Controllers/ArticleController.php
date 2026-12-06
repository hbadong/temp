<?php
final class ArticleController
{
    public function index(): void
    {
        $page = page_no();
        $per = 12;
        $total = (int) Db::value('SELECT COUNT(*) FROM qm_article WHERE status = 1');
        $rows = Db::all(
            'SELECT id, slug, title, summary, created_at FROM qm_article WHERE status = 1
             ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per)
        );
        page_guard($total, $per);
        view('article/index', [
            'breadcrumb' => ['首页' => '/', '起名知识' => ''],
            'title'    => '起名知识 · ' . app('name'),
            'articles' => $rows,
            'page'     => $page,
            'pages'    => max(1, (int) ceil($total / $per)),
        ]);
    }

    public function show(array $params): void
    {
        $row = Db::one('SELECT * FROM qm_article WHERE slug = ? AND status = 1', [$params['slug']]);
        if (!$row) {
            http_response_code(404);
            view('errors/404', ['title' => '文章不存在']);
            return;
        }
        view_bump('qm_article', (int) $row['id']);
        $related = Db::all(
            'SELECT slug, title FROM qm_article WHERE status = 1 AND id <> ? ORDER BY id DESC LIMIT 6',
            [$row['id']]
        );
        view('article/show', [
            'title'   => $row['title'] . ' · ' . app('name'),
            'desc'    => $row['summary'],
            'row'     => $row,
            'related' => $related,
        ]);
    }
}
