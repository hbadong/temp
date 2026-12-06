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
if ($driver === 'sqlite') {
    echo "提示：当前是 SQLite（只建议本地开发验证用）；生产环境请设 QM_DB_DRIVER=mysql。\n";
}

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
            freq INTEGER DEFAULT 1, imagery TEXT DEFAULT '', polarity TEXT DEFAULT 'neutral',
            is_trendy INTEGER DEFAULT 0, structure TEXT DEFAULT '',
            semantic TEXT DEFAULT '', tone TEXT DEFAULT '中', era TEXT DEFAULT 'classic',
            status INTEGER DEFAULT 1, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS qm_surname (
            id INTEGER PRIMARY KEY AUTOINCREMENT, surname TEXT NOT NULL UNIQUE, pinyin TEXT DEFAULT '',
            type INTEGER DEFAULT 1, strokes TEXT DEFAULT '', origin TEXT DEFAULT '', created_at TEXT)",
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
            culture INTEGER DEFAULT 0, metaphysics INTEGER DEFAULT 0, tags TEXT DEFAULT '',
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
// 老库补列：已存在的库缺字段时自动 ALTER。
// DDL 必须按驱动分开写：SQLite 的 `TEXT DEFAULT ''` 在 MySQL 上不合法
//（MySQL 8 起 TEXT/BLOB 列不允许有默认值），照搬过去会被 catch 静默吞掉，
// 表现成「补列跑过了」但列根本没建出来。两种定义与 sql/schema.sql 的类型保持一致。
$migrations = [
    // 表, 列, SQLite 定义, MySQL 定义
    ['qm_char',    'freq',         'INTEGER DEFAULT 1',      'INT UNSIGNED NOT NULL DEFAULT 1'],
    ['qm_char',    'imagery',      "TEXT DEFAULT ''",        "VARCHAR(16) NOT NULL DEFAULT ''"],
    ['qm_char',    'polarity',     "TEXT DEFAULT 'neutral'", "VARCHAR(8) NOT NULL DEFAULT 'neutral'"],
    ['qm_char',    'is_trendy',    'INTEGER DEFAULT 0',      'TINYINT NOT NULL DEFAULT 0'],
    ['qm_char',    'structure',    "TEXT DEFAULT ''",        "VARCHAR(8) NOT NULL DEFAULT ''"],
    ['qm_char',    'semantic',     "TEXT DEFAULT ''",        "VARCHAR(8) NOT NULL DEFAULT ''"],
    ['qm_char',    'tone',         "TEXT DEFAULT '中'",       "VARCHAR(4) NOT NULL DEFAULT '中'"],
    ['qm_char',    'era',          "TEXT DEFAULT 'classic'", "VARCHAR(8) NOT NULL DEFAULT 'classic'"],
    ['qm_surname', 'origin',       "TEXT DEFAULT ''",        "VARCHAR(500) NOT NULL DEFAULT ''"],
    ['qm_name',    'culture',      'INTEGER DEFAULT 0',      'TINYINT UNSIGNED NOT NULL DEFAULT 0'],
    ['qm_name',    'metaphysics',  'INTEGER DEFAULT 0',      'TINYINT UNSIGNED NOT NULL DEFAULT 0'],
    ['qm_name',    'tags',         "TEXT DEFAULT ''",        "VARCHAR(160) NOT NULL DEFAULT ''"],
];
$added = 0;
$failed = [];
foreach ($migrations as [$t, $col, $ddlSqlite, $ddlMysql]) {
    try {
        $pdo->exec("ALTER TABLE {$t} ADD COLUMN {$col} " . ($driver === 'sqlite' ? $ddlSqlite : $ddlMysql));
        $added++;
    } catch (Throwable $e) {
        // 字段已存在属正常；其余错误必须报出来，否则「补列静默失败」会一直藏着
        if (stripos($e->getMessage(), 'duplicate column') === false) {
            $failed[] = "{$t}.{$col}: " . $e->getMessage();
        }
    }
}
echo "建表完成" . ($added > 0 ? "（补列 {$added} 个）" : "") . "\n";
foreach ($failed as $f) {
    echo "  [警告] 补列失败 {$f}\n";
}

// 老库补索引：名字页的相关推荐块（同姓 / 含某个字 / 同五行）此前都要全表扫描。
// 用覆盖索引把扫描量压下来——只取 id/name/wuxing/score 四列时不必再回表读整行
//（qm_name 每行含 summary，整行约 1.5KB；索引行约 50B）。
// 索引名与 sql/schema.sql 保持一致，避免 MySQL 侧（schema 已建）与 SQLite 侧
//（靠这里补建）出现两套同列不同名的重复索引。
$indexes = [
    ['idx_surname', 'qm_name', 'surname, score DESC, id, name, wuxing'],
    ['idx_gender',  'qm_name', 'gender, score DESC, id, name, wuxing'],
    // gender 必须留在索引里：首页「全站索引」按 score DESC 取 240 行并读 gender，
    // 少了这一列就从覆盖索引退化成逐行回表（实测 0.054s → 0.568s，首页总耗时翻倍）。
    ['idx_rel',     'qm_name', 'score DESC, id, name, gender, wuxing'],
    // 标签聚合（首页与 /tag/ 都要用）按 tags 分组，缺索引时每次都要扫全表并读出 tags 列
    ['idx_tags',    'qm_name', 'tags'],
];

/** 读取索引当前的列顺序；索引不存在返回 null。 */
function index_columns(PDO $pdo, string $driver, string $table, string $name): ?array
{
    try {
        if ($driver === 'sqlite') {
            $rows = $pdo->query('PRAGMA index_info(' . $pdo->quote($name) . ')')->fetchAll(PDO::FETCH_ASSOC);
            return $rows ? array_column($rows, 'name') : null;
        }
        $st = $pdo->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
        $st->execute([$name]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) { return null; }
        usort($rows, static fn($a, $b) => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']);
        return array_column($rows, 'Column_name');
    } catch (Throwable $e) {
        return null;
    }
}

/** 删除索引（两种方言语法不同）。 */
function drop_index(PDO $pdo, string $driver, string $table, string $name): void
{
    $pdo->exec($driver === 'sqlite'
        ? "DROP INDEX IF EXISTS `{$name}`"
        : "DROP INDEX `{$name}` ON `{$table}`");
}

// 历史遗留的重复索引：早期版本用 idx_qm_name_* 命名，后来与 sql/schema.sql 统一成 idx_*，
// 但旧索引一直留在库里，与 idx_* 列完全相同，每次写入都要多维护 4 个索引。
$obsolete = ['idx_qm_name_surname', 'idx_qm_name_gender', 'idx_qm_name_rel', 'idx_qm_name_tags'];
$idxDropped = [];
foreach ($obsolete as $iname) {
    if (index_columns($pdo, $driver, 'qm_name', $iname) !== null) {
        try {
            drop_index($pdo, $driver, 'qm_name', $iname);
            $idxDropped[] = $iname;
        } catch (Throwable $e) {
            echo "  [警告] 删除废弃索引 {$iname} 失败: {$e->getMessage()}\n";
        }
    }
}

$idxAdded = 0;
$idxRebuilt = [];
$idxFailed = [];
foreach ($indexes as [$iname, $itable, $icol]) {
    $want = array_map(
        static fn($c) => trim(preg_replace('/\s+(DESC|ASC)$/i', '', trim($c))),
        explode(',', $icol)
    );
    $have = index_columns($pdo, $driver, $itable, $iname);
    if ($have !== null && $have !== $want) {
        // 同名但列不同：CREATE 会被重名挡下并静默跳过，必须先删后建，否则新口径永远不生效
        try {
            drop_index($pdo, $driver, $itable, $iname);
            $idxRebuilt[] = $iname;
            $have = null;
        } catch (Throwable $e) {
            $idxFailed[] = "{$iname} 重建失败: {$e->getMessage()}";
            continue;
        }
    }
    if ($have === null) {
        try {
            $pdo->exec("CREATE INDEX {$iname} ON {$itable} ({$icol})");
            $idxAdded++;
        } catch (Throwable $e) {
            // 索引已存在属正常（MySQL：Duplicate key name；SQLite：index ... already exists）；
            // 其余错误必须报出来，否则「索引没建上」会让查询悄悄退化成全表扫描
            $msg = $e->getMessage();
            if (stripos($msg, 'duplicate key name') === false && stripos($msg, 'already exists') === false) {
                $idxFailed[] = "{$iname}: {$msg}";
            }
        }
    }
}
echo "索引就绪" . ($idxAdded > 0 ? "（新建 {$idxAdded} 个）" : "")
   . ($idxRebuilt ? "（重建 " . implode(',', $idxRebuilt) . "）" : "")
   . ($idxDropped ? "（清理废弃 " . count($idxDropped) . " 个）" : "") . "\n";
foreach ($idxFailed as $f) {
    echo "  [警告] 建索引失败 {$f}\n";
}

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
        'wuxing_method' => $c['wuxing_method'],
        'freq' => (int) ($c['freq'] ?? 1),
        'imagery' => (string) ($c['imagery'] ?? ''),
        'polarity' => (string) ($c['polarity'] ?? 'neutral'),
        'is_trendy' => (int) ($c['is_trendy'] ?? 0),
        'structure' => (string) ($c['structure'] ?? ''),
        'semantic' => (string) ($c['semantic'] ?? ''),
        'tone' => (string) ($c['tone'] ?? '中'),
        'era' => (string) ($c['era'] ?? 'classic'),
        'status' => 1, 'created_at' => $now,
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
        'type' => (int) $r['type'], 'strokes' => $strokes,
        'origin' => (string) ($r['origin'] ?? ''), 'created_at' => $now,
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

// ---------- 知识文章（正文来自 data/articles.json） ----------
$articles = json_decode((string) @file_get_contents(__DIR__ . '/../data/articles.json'), true) ?: [];
if (!$articles) {
    echo "知识文章: 未找到 data/articles.json，跳过\n";
}
$refreshArticles = in_array('--refresh-articles', $argv ?? [], true);
$added = 0;
$updated = 0;
foreach ($articles as $a) {
    if (empty($a['slug'])) {
        continue;
    }
    $row = [
        'title'    => (string) ($a['title'] ?? ''),
        'category' => (string) ($a['category'] ?? 'zhishi'),
        'summary'  => (string) ($a['summary'] ?? ''),
        'content'  => (string) ($a['content'] ?? ''),
    ];
    $id = Db::value('SELECT id FROM qm_article WHERE slug = ?', [$a['slug']]);
    if (!$id) {
        Db::insert('qm_article', $row + [
            'slug' => (string) $a['slug'], 'views' => 0, 'status' => 1, 'created_at' => $now,
        ]);
        $added++;
    } elseif ($refreshArticles) {
        // 只刷新内容字段，不动 views / created_at / status
        Db::update('qm_article', $row, 'id = ?', [$id]);
        $updated++;
    }
}
echo "知识文章: 新增 {$added} 篇"
    . ($refreshArticles ? "，刷新 {$updated} 篇" : "")
    . "（data/articles.json 共 " . count($articles) . " 篇）\n";
if ($articles && !$refreshArticles) {
    echo "  提示：库中已存在的文章不会自动改正文；articles.json 内容有更新时加 --refresh-articles 重跑。\n";
}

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
// 建表/播种可能改了内容，页面缓存整体失效
echo "页面缓存已清空 " . PageCache::flush() . " 个文件\n";
$sm = SitemapController::write();
echo $sm['ok']
    ? "sitemap 已重新生成：{$sm['urls']} 条 URL，{$sm['bytes']} 字节\n"
    : "sitemap 未生成：{$sm['reason']}\n";

