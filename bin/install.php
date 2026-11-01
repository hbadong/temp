<?php
/**
 * 安装脚本：建表 + 导入种子数据 + 创建后台账号 + 预生成 SEO 页面。
 * 用法：php bin/install.php [--force]
 *   --force  清空已有表后重建（危险，仅用于开发环境）
 */
require __DIR__ . '/../app/bootstrap.php';

$force = in_array('--force', $argv ?? [], true);
$driver = Config::get('db.driver');
echo "驱动: {$driver}\n";

$pdo = Db::pdo();

/** SQLite 版表结构（与 sql/schema.sql 等价，用于免装数据库的本地验证） */
function sqlite_schema(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS qm_char (
            id INTEGER PRIMARY KEY AUTOINCREMENT, `char` TEXT NOT NULL UNIQUE, pinyin TEXT DEFAULT '',
            strokes INTEGER DEFAULT 0, kangxi_strokes INTEGER DEFAULT 0, wuxing TEXT DEFAULT '土',
            radical TEXT DEFAULT '', radical_key TEXT DEFAULT '', gender TEXT DEFAULT 'u',
            is_common INTEGER DEFAULT 1, meaning TEXT DEFAULT '', wuxing_method TEXT DEFAULT 'radical',
            status INTEGER DEFAULT 1, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS qm_surname (
            id INTEGER PRIMARY KEY AUTOINCREMENT, surname TEXT NOT NULL UNIQUE, pinyin TEXT DEFAULT '',
            type INTEGER DEFAULT 1, strokes TEXT DEFAULT '', created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS qm_poem (
            id INTEGER PRIMARY KEY AUTOINCREMENT, `char` TEXT NOT NULL, line TEXT, source TEXT, author TEXT DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS qm_order (
            id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT NOT NULL UNIQUE, scene TEXT DEFAULT 'bbqm',
            surname TEXT, sex INTEGER DEFAULT 1, birth_time TEXT, birth_place TEXT DEFAULT '',
            amount NUMERIC DEFAULT 9.90, status INTEGER DEFAULT 0, pay_channel TEXT DEFAULT '',
            paid_at TEXT, bazi_json TEXT, free_json TEXT, paid_json TEXT,
            ip TEXT DEFAULT '', ua TEXT DEFAULT '', created_at TEXT, updated_at TEXT)",
        "CREATE TABLE IF NOT EXISTS qm_name (
            id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, surname TEXT DEFAULT '',
            pinyin TEXT DEFAULT '', gender TEXT DEFAULT 'u', wuxing TEXT DEFAULT '', score INTEGER DEFAULT 0,
            summary TEXT DEFAULT '', content TEXT, views INTEGER DEFAULT 0, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS qm_char_page (
            id INTEGER PRIMARY KEY AUTOINCREMENT, `char` TEXT NOT NULL UNIQUE, title TEXT DEFAULT '',
            content TEXT, views INTEGER DEFAULT 0, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS qm_article (
            id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT NOT NULL UNIQUE, title TEXT, category TEXT DEFAULT 'zhishi',
            summary TEXT DEFAULT '', content TEXT, views INTEGER DEFAULT 0, status INTEGER DEFAULT 1, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS qm_search_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT, keyword TEXT NOT NULL, ip TEXT DEFAULT '', created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS qm_admin (
            id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL UNIQUE, password_hash TEXT,
            last_login_at TEXT, created_at TEXT)",
    ];
}

$tables = ['qm_char', 'qm_surname', 'qm_poem', 'qm_order', 'qm_name', 'qm_char_page',
           'qm_article', 'qm_search_log', 'qm_admin'];

if ($force) {
    echo "清空既有表...\n";
    foreach (array_reverse($tables) as $t) {
        try { $pdo->exec("DROP TABLE IF EXISTS {$t}"); } catch (Throwable $e) {}
    }
}

if ($driver === 'sqlite') {
    foreach (sqlite_schema() as $sql) {
        $pdo->exec($sql);
    }
} else {
    $sql = file_get_contents(__DIR__ . '/../sql/schema.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        if ($stmt !== '' && stripos($stmt, 'SET NAMES') !== 0) {
            $pdo->exec($stmt);
        }
    }
}
echo "建表完成\n";

// ---------- 导入字库 ----------
$chars = json_decode(file_get_contents(__DIR__ . '/../data/chars.json'), true) ?: [];
$now = date('Y-m-d H:i:s');
$n = 0;
foreach ($chars as $c) {
    $exists = Db::value('SELECT id FROM qm_char WHERE `char` = ?', [$c['char']]);
    $data = [
        'char' => $c['char'], 'pinyin' => $c['pinyin'], 'strokes' => $c['strokes'],
        'kangxi_strokes' => $c['kangxi_strokes'], 'wuxing' => $c['wuxing'],
        'radical' => $c['radical'], 'radical_key' => $c['radical_key'], 'gender' => $c['gender'],
        'is_common' => $c['is_common'], 'meaning' => $c['meaning'],
        'wuxing_method' => $c['wuxing_method'], 'status' => 1, 'created_at' => $now,
    ];
    if ($exists) {
        Db::update('qm_char', $data, 'id = ?', [$exists]);
    } else {
        Db::insert('qm_char', $data);
    }
    $n++;
}
echo "字库导入: {$n} 字\n";

// ---------- 导入姓氏笔画 ----------
$surnames = json_decode(file_get_contents(__DIR__ . '/../data/surnames.json'), true) ?: [];
foreach ($surnames as $r) {
    $strokes = is_array($r['strokes']) ? implode(',', $r['strokes']) : (string) $r['strokes'];
    $exists = Db::value('SELECT id FROM qm_surname WHERE surname = ?', [$r['surname']]);
    $data = [
        'surname' => $r['surname'], 'pinyin' => $r['pinyin'],
        'type' => (int) $r['type'], 'strokes' => $strokes, 'created_at' => $now,
    ];
    if ($exists) { Db::update('qm_surname', $data, 'id = ?', [$exists]); }
    else { Db::insert('qm_surname', $data); }
}
echo "姓氏笔画导入: " . count($surnames) . " 条\n";

// ---------- 导入诗词 ----------
$poems = json_decode(file_get_contents(__DIR__ . '/../data/poems.json'), true) ?: [];
$pdo->exec('DELETE FROM qm_poem');
foreach ($poems as [$ch, $line, $src]) {
    $author = '';
    if (preg_match('/^(.*?)《(.*?)》$/u', $src, $m)) {
        $author = trim($m[1]);
    }
    Db::insert('qm_poem', ['char' => $ch, 'line' => $line, 'source' => $src, 'author' => $author]);
}
echo "诗词出处导入: " . count($poems) . " 条\n";

// ---------- 示例文章 ----------
$articles = [
    ['qiming-jichu', '起名的三个基本维度：音、形、义', 'zhishi',
     '音律顺口、字形匀称、字义正向，是判断一个名字是否好用的基础标准。'],
    ['wuxing-rumen', '五行与起名：喜用神到底怎么用', 'zhishi',
     '八字排盘后如何判断日主强弱，并据此确定喜用五行。'],
    ['bazi-paipan', '八字排盘怎么排：年月日时四柱的确定方法', 'zhishi',
     '年柱以立春为界、月柱看节气、日柱按儒略日推算、时柱用五鼠遁。'],
    ['wuge-shuli', '五格数理是怎么算出来的', 'zhishi',
     '天格、人格、地格、外格、总格的计算规则与常见误区。'],
    ['kangxi-bihua', '康熙笔画与简体笔画为什么不一样', 'zhishi',
     '部首归部差异导致笔画数不同，起名取数应统一口径。'],
];
foreach ($articles as [$slug, $title, $cat, $sum]) {
    if (!Db::value('SELECT id FROM qm_article WHERE slug = ?', [$slug])) {
        Db::insert('qm_article', [
            'slug' => $slug, 'title' => $title, 'category' => $cat, 'summary' => $sum,
            'content' => $sum . "\n\n（正文内容可在后台编辑补充。）",
            'views' => 0, 'status' => 1, 'created_at' => $now,
        ]);
    }
}
echo "示例文章: " . count($articles) . " 篇\n";

// ---------- 后台账号 ----------
$user = 'admin';
$pass = 'qiming@2026';
if (!Db::value('SELECT id FROM qm_admin WHERE username = ?', [$user])) {
    Db::insert('qm_admin', [
        'username' => $user,
        'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
        'created_at' => $now,
    ]);
    echo "后台账号已创建: {$user} / {$pass}（请登录后立即修改）\n";
} else {
    echo "后台账号已存在，跳过\n";
}

echo "\n安装完成。\n";
