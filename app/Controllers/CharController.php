<?php
/** 汉字详情页（SEO）：属性 + 字义 + 可组合名字，全部由字库数据生成 */
final class CharController
{
    public function show(array $params): void
    {
        $char = $params['char'];
        if (!preg_match('/^[\x{4e00}-\x{9fa5}]$/u', $char)) {
            http_response_code(404);
            view('errors/404', ['title' => '汉字不存在']);
            return;
        }
        $row = Db::one('SELECT * FROM qm_char WHERE `char` = ? AND status = 1', [$char]);
        if (!$row) {
            http_response_code(404);
            view('errors/404', ['title' => '该字暂未收录']);
            return;
        }
        $poem = Db::one('SELECT * FROM qm_poem WHERE `char` = ? LIMIT 1', [$char]);
        // 同五行、性别兼容的搭配字
        $partners = Db::all(
            "SELECT `char`, pinyin, wuxing, meaning FROM qm_char
             WHERE status = 1 AND is_common = 1 AND `char` <> ?
               AND wuxing = ? ORDER BY strokes LIMIT 16",
            [$char, $row['wuxing']]
        );
        $combos = [];
        foreach (array_slice($partners, 0, 8) as $p) {
            $combos[] = $char . $p['char'];
            $combos[] = $p['char'] . $char;
        }

        view('char/show', [
            'title'   => $char . '字的起名寓意与含义_' . $char . '字取名有什么意义 · ' . app('name'),
            'desc'    => mb_substr($row['meaning'], 0, 120),
            'row'     => $row,
            'poem'    => $poem,
            'partners'=> $partners,
            'combos'  => array_slice($combos, 0, 12),
        ]);
    }
}
