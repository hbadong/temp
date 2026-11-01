<?php
/**
 * 名字出处（诗词/典籍）。
 * 设计原则：只输出「已校对库」中确实包含该字的条目；未命中则不输出出处，
 * 绝不生成或拼接未经核实的引文——这是同类站点最常见的可信度塌陷点。
 */
final class Poem
{
    public static function forChars(array $chars): array
    {
        if (!$chars) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($chars), '?'));
        $rows = Db::all("SELECT `char`, line, source, author FROM qm_poem WHERE `char` IN ($ph)", $chars);
        $out = [];
        foreach ($rows as $r) {
            $out[$r['char']] = [
                'line'   => $r['line'],
                'source' => $r['source'],
                'author' => $r['author'],
            ];
        }
        return $out;
    }
}
