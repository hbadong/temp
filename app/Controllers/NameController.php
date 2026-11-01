<?php
/** 名字详情页（SEO 落地页，数据来自预生成的 qm_name） */
final class NameController
{
    public function show(array $params): void
    {
        $id = (int) $params['id'];
        $row = Db::one('SELECT * FROM qm_name WHERE id = ?', [$id]);
        if (!$row) {
            http_response_code(404);
            view('errors/404', ['title' => '名字不存在']);
            return;
        }
        Db::run('UPDATE qm_name SET views = views + 1 WHERE id = ?', [$id]);
        $related = Db::all(
            "SELECT id, name, wuxing, score FROM qm_name WHERE id <> ? AND gender = ? ORDER BY score DESC LIMIT 12",
            [$id, $row['gender']]
        );
        view('name/show', [
            'title'   => $row['name'] . '是什么意思_' . $row['name'] . '的寓意与打分 · ' . app('name'),
            'desc'    => mb_substr(strip_tags((string) $row['summary']), 0, 120),
            'row'     => $row,
            'related' => $related,
        ]);
    }
}
