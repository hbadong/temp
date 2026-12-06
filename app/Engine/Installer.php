<?php
/**
 * 安装器：建表、补列、补索引、导入种子数据、创建后台账号。
 *
 * 从 bin/install.php 抽取出来，供 CLI 安装脚本与 Web 安装向导共用：
 * 两处各写一套建表语句，迟早会随迭代出现不一致（补列、索引口径尤其容易漏改）。
 *
 * 所有方法都接收 PDO 而不是走 Db 静态连接——安装向导里配置刚写进 .env，
 * 同一请求内 Db 持有的仍是旧连接，直接传 PDO 才能保证操作落在刚配置的库上。
 */
final class Installer
{
    /** 需要建的表；删除时按逆序执行以照顾外键 */
    public static function tables(): array
    {
        return ['qm_char', 'qm_surname', 'qm_poem', 'qm_order', 'qm_name', 'qm_char_page',
                'qm_article', 'qm_search_log', 'qm_admin'];
    }

    /** SQLite 版表结构（与 sql/schema.sql 等价，用于免装数据库的本地验证） */
    public static function sqliteSchema(): array
    {
        return [
            "CREATE TABLE IF NOT EXISTS qm_char (
                id INTEGER PRIMARY KEY AUTOINCREMENT, `char` TEXT NOT NULL UNIQUE, pinyin TEXT DEFAULT '',
                strokes INTEGER DEFAULT 0, kangxi_strokes INTEGER DEFAULT 0, wuxing TEXT DEFAULT '土',
                radical TEXT DEFAULT '', radical_key TEXT DEFAULT '', gender TEXT DEFAULT 'u',
                is_common INTEGER DEFAULT 1, meaning TEXT DEFAULT '', wuxing_method TEXT DEFAULT 'radical',
                freq INTEGER DEFAULT 1, imagery TEXT DEFAULT '', polarity TEXT DEFAULT 'neutral',
                structure TEXT DEFAULT '',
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

    /** 建表：SQLite 用内联结构，MySQL 读 sql/schema.sql */
    public static function createTables(PDO $pdo, string $driver, string $root): void
    {
        if ($driver === 'sqlite') {
            foreach (self::sqliteSchema() as $sql) {
                $pdo->exec($sql);
            }
            return;
        }
        $sql = (string) @file_get_contents($root . '/sql/schema.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            if ($stmt !== '' && stripos($stmt, 'SET NAMES') !== 0) {
                $pdo->exec($stmt);
            }
        }
    }

    /**
     * 老库补列。
     * DDL 必须按驱动分开写：SQLite 的 `TEXT DEFAULT ''` 在 MySQL 上不合法
     * （MySQL 8 起 TEXT/BLOB 列不允许有默认值），照搬过去会被 catch 静默吞掉，
     * 表现成「补列跑过了」但列根本没建出来。
     */
    public static function migrations(): array
    {
        return [
            ['qm_char',    'freq',         'INTEGER DEFAULT 1',      'INT UNSIGNED NOT NULL DEFAULT 1'],
            ['qm_char',    'imagery',      "TEXT DEFAULT ''",        "VARCHAR(16) NOT NULL DEFAULT ''"],
            ['qm_char',    'polarity',     "TEXT DEFAULT 'neutral'", "VARCHAR(8) NOT NULL DEFAULT 'neutral'"],
            ['qm_char',    'structure',    "TEXT DEFAULT ''",        "VARCHAR(8) NOT NULL DEFAULT ''"],
            ['qm_char',    'semantic',     "TEXT DEFAULT ''",        "VARCHAR(8) NOT NULL DEFAULT ''"],
            ['qm_char',    'tone',         "TEXT DEFAULT '中'",       "VARCHAR(4) NOT NULL DEFAULT '中'"],
            ['qm_char',    'era',          "TEXT DEFAULT 'classic'", "VARCHAR(8) NOT NULL DEFAULT 'classic'"],
            ['qm_surname', 'origin',       "TEXT DEFAULT ''",        "VARCHAR(500) NOT NULL DEFAULT ''"],
            ['qm_name',    'culture',      'INTEGER DEFAULT 0',      'TINYINT UNSIGNED NOT NULL DEFAULT 0'],
            ['qm_name',    'metaphysics',  'INTEGER DEFAULT 0',      'TINYINT UNSIGNED NOT NULL DEFAULT 0'],
            ['qm_name',    'tags',         "TEXT DEFAULT ''",        "VARCHAR(160) NOT NULL DEFAULT ''"],
        ];
    }

    /** @return array{added:int,failed:array<int,string>} */
    public static function migrateColumns(PDO $pdo, string $driver): array
    {
        $added = 0;
        $failed = [];
        foreach (self::migrations() as [$t, $col, $ddlSqlite, $ddlMysql]) {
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
        return ['added' => $added, 'failed' => $failed];
    }

    /** 名字页相关推荐块要用的覆盖索引 */
    public static function indexDefs(): array
    {
        return [
            ['idx_surname', 'qm_name', 'surname, score DESC, id, name, wuxing'],
            ['idx_gender',  'qm_name', 'gender, score DESC, id, name, wuxing'],
            // gender 必须留在索引里：首页「全站索引」按 score DESC 取 240 行并读 gender，
            // 少了这一列就从覆盖索引退化成逐行回表（实测 0.054s → 0.568s，首页总耗时翻倍）。
            ['idx_rel',     'qm_name', 'score DESC, id, name, gender, wuxing'],
            // 标签聚合（首页与 /tag/ 都要用）按 tags 分组，缺索引时每次都要扫全表并读出 tags 列
            ['idx_tags',    'qm_name', 'tags'],
        ];
    }

    /** 读取索引当前的列顺序；索引不存在返回 null */
    public static function indexColumns(PDO $pdo, string $driver, string $table, string $name): ?array
    {
        try {
            if ($driver === 'sqlite') {
                $rows = $pdo->query('PRAGMA index_info(' . $pdo->quote($name) . ')')->fetchAll(PDO::FETCH_ASSOC);
                return $rows ? array_column($rows, 'name') : null;
            }
            $st = $pdo->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
            $st->execute([$name]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) {
                return null;
            }
            usort($rows, static fn($a, $b) => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']);
            return array_column($rows, 'Column_name');
        } catch (Throwable $e) {
            return null;
        }
    }

    /** 删除索引（两种方言语法不同） */
    public static function dropIndex(PDO $pdo, string $driver, string $table, string $name): void
    {
        $pdo->exec($driver === 'sqlite'
            ? "DROP INDEX IF EXISTS `{$name}`"
            : "DROP INDEX `{$name}` ON `{$table}`");
    }

    /** @return array{added:int,rebuilt:array<int,string>,dropped:array<int,string>,failed:array<int,string>} */
    public static function ensureIndexes(PDO $pdo, string $driver): array
    {
        // 历史遗留的重复索引：早期版本用 idx_qm_name_* 命名，后来与 sql/schema.sql 统一成 idx_*，
        // 但旧索引一直留在库里，与 idx_* 列完全相同，每次写入都要多维护 4 个索引。
        $obsolete = ['idx_qm_name_surname', 'idx_qm_name_gender', 'idx_qm_name_rel', 'idx_qm_name_tags'];
        $dropped = [];
        $failed = [];
        foreach ($obsolete as $iname) {
            if (self::indexColumns($pdo, $driver, 'qm_name', $iname) !== null) {
                try {
                    self::dropIndex($pdo, $driver, 'qm_name', $iname);
                    $dropped[] = $iname;
                } catch (Throwable $e) {
                    $failed[] = "删除废弃索引 {$iname} 失败: " . $e->getMessage();
                }
            }
        }
        $added = 0;
        $rebuilt = [];
        foreach (self::indexDefs() as [$iname, $itable, $icol]) {
            $want = array_map(
                static fn($c) => trim(preg_replace('/\s+(DESC|ASC)$/i', '', trim($c))),
                explode(',', $icol)
            );
            $have = self::indexColumns($pdo, $driver, $itable, $iname);
            if ($have !== null && $have !== $want) {
                // 同名但列不同：CREATE 会被重名挡下并静默跳过，必须先删后建，否则新口径永远不生效
                try {
                    self::dropIndex($pdo, $driver, $itable, $iname);
                    $rebuilt[] = $iname;
                    $have = null;
                } catch (Throwable $e) {
                    $failed[] = "{$iname} 重建失败: " . $e->getMessage();
                    continue;
                }
            }
            if ($have === null) {
                try {
                    $pdo->exec("CREATE INDEX {$iname} ON {$itable} ({$icol})");
                    $added++;
                } catch (Throwable $e) {
                    // 索引已存在属正常（MySQL：Duplicate key name；SQLite：index ... already exists）；
                    // 其余错误必须报出来，否则「索引没建上」会让查询悄悄退化成全表扫描
                    $msg = $e->getMessage();
                    if (stripos($msg, 'duplicate key name') === false && stripos($msg, 'already exists') === false) {
                        $failed[] = "{$iname}: {$msg}";
                    }
                }
            }
        }
        return ['added' => $added, 'rebuilt' => $rebuilt, 'dropped' => $dropped, 'failed' => $failed];
    }

    /** 通用 upsert（安装期不依赖 Db 静态连接） */
    private static function upsert(PDO $pdo, string $table, string $keyCol, string $keyVal, array $data): void
    {
        $st = $pdo->prepare("SELECT 1 FROM {$table} WHERE `{$keyCol}` = ? LIMIT 1");
        $st->execute([$keyVal]);
        $exists = $st->fetchColumn() !== false;
        if ($exists) {
            $sets = implode(',', array_map(static fn($c) => "`{$c}`=?", array_keys($data)));
            $pdo->prepare("UPDATE {$table} SET {$sets} WHERE `{$keyCol}` = ?")
                ->execute(array_merge(array_values($data), [$keyVal]));
            return;
        }
        $cols = implode(',', array_map(static fn($c) => "`{$c}`", array_keys($data)));
        $ph = implode(',', array_fill(0, count($data), '?'));
        $pdo->prepare("INSERT INTO {$table} ({$cols}) VALUES ({$ph})")->execute(array_values($data));
    }

    /** 导入字库 @return int 导入条数 */
    public static function seedChars(PDO $pdo, string $root): int
    {
        $chars = json_decode((string) @file_get_contents($root . '/data/chars.json'), true) ?: [];
        $now = date('Y-m-d H:i:s');
        $n = 0;
        foreach ($chars as $c) {
            if (empty($c['char'])) {
                continue;
            }
            self::upsert($pdo, 'qm_char', 'char', (string) $c['char'], [
                'char' => $c['char'], 'pinyin' => (string) ($c['pinyin'] ?? ''), 'strokes' => (int) ($c['strokes'] ?? 0),
                'kangxi_strokes' => (int) ($c['kangxi_strokes'] ?? 0), 'wuxing' => (string) ($c['wuxing'] ?? '土'),
                'radical' => (string) ($c['radical'] ?? ''), 'radical_key' => (string) ($c['radical_key'] ?? ''),
                'gender' => (string) ($c['gender'] ?? 'u'), 'is_common' => (int) ($c['is_common'] ?? 1),
                'meaning' => (string) ($c['meaning'] ?? ''), 'wuxing_method' => (string) ($c['wuxing_method'] ?? 'radical'),
                'freq' => (int) ($c['freq'] ?? 1), 'imagery' => (string) ($c['imagery'] ?? ''),
                'polarity' => (string) ($c['polarity'] ?? 'neutral'),
                'structure' => (string) ($c['structure'] ?? ''), 'semantic' => (string) ($c['semantic'] ?? ''),
                'tone' => (string) ($c['tone'] ?? '中'), 'era' => (string) ($c['era'] ?? 'classic'),
                'status' => 1, 'created_at' => $now,
            ]);
            $n++;
        }
        return $n;
    }

    /** 导入姓氏笔画 @return int */
    public static function seedSurnames(PDO $pdo, string $root): int
    {
        $rows = json_decode((string) @file_get_contents($root . '/data/surnames.json'), true) ?: [];
        $now = date('Y-m-d H:i:s');
        foreach ($rows as $r) {
            if (empty($r['surname'])) {
                continue;
            }
            self::upsert($pdo, 'qm_surname', 'surname', (string) $r['surname'], [
                'surname' => $r['surname'], 'pinyin' => (string) ($r['pinyin'] ?? ''),
                'type' => (int) ($r['type'] ?? 1),
                'strokes' => is_array($r['strokes'] ?? null) ? implode(',', $r['strokes']) : (string) ($r['strokes'] ?? ''),
                'origin' => (string) ($r['origin'] ?? ''), 'created_at' => $now,
            ]);
        }
        return count($rows);
    }

    /** 导入诗词出处 @return int */
    public static function seedPoems(PDO $pdo, string $root): int
    {
        $poems = json_decode((string) @file_get_contents($root . '/data/poems.json'), true) ?: [];
        $pdo->exec('DELETE FROM qm_poem');
        $st = $pdo->prepare('INSERT INTO qm_poem (`char`, line, source, author) VALUES (?,?,?,?)');
        foreach ($poems as $p) {
            $ch = (string) ($p[0] ?? '');
            if ($ch === '') {
                continue;
            }
            $src = (string) ($p[2] ?? '');
            $author = '';
            if (preg_match('/^(.*?)《(.*?)》$/u', $src, $m)) {
                $author = trim($m[1]);
            }
            $st->execute([$ch, (string) ($p[1] ?? ''), $src, $author]);
        }
        return count($poems);
    }

    /**
     * 导入知识文章。
     * @return array{added:int,updated:int,total:int}
     */
    public static function seedArticles(PDO $pdo, string $root, bool $refresh = false): array
    {
        $articles = json_decode((string) @file_get_contents($root . '/data/articles.json'), true) ?: [];
        $now = date('Y-m-d H:i:s');
        $added = 0;
        $updated = 0;
        foreach ($articles as $a) {
            $slug = (string) ($a['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $row = [
                'title'    => (string) ($a['title'] ?? ''),
                'category' => (string) ($a['category'] ?? 'zhishi'),
                'summary'  => (string) ($a['summary'] ?? ''),
                'content'  => (string) ($a['content'] ?? ''),
            ];
            $st = $pdo->prepare('SELECT id FROM qm_article WHERE slug = ? LIMIT 1');
            $st->execute([$slug]);
            $id = $st->fetchColumn();
            if ($id === false) {
                self::upsert($pdo, 'qm_article', 'slug', $slug, $row + [
                    'slug' => $slug, 'views' => 0, 'status' => 1, 'created_at' => $now,
                ]);
                $added++;
            } elseif ($refresh) {
                // 只刷新内容字段，不动 views / created_at / status
                self::upsert($pdo, 'qm_article', 'slug', $slug, $row);
                $updated++;
            }
        }
        return ['added' => $added, 'updated' => $updated, 'total' => count($articles)];
    }

    /** 创建后台账号；已存在返回 false */
    public static function createAdmin(PDO $pdo, string $user, string $pass): bool
    {
        $st = $pdo->prepare('SELECT id FROM qm_admin WHERE username = ? LIMIT 1');
        $st->execute([$user]);
        if ($st->fetchColumn() !== false) {
            return false;
        }
        $pdo->prepare('INSERT INTO qm_admin (username, password_hash, created_at) VALUES (?,?,?)')
            ->execute([$user, password_hash($pass, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
        return true;
    }

    /**
     * 完整安装：建表 → 补列 → 补索引 → 导入种子数据 → 创建管理员。
     * 步骤与 bin/install.php 的输出一一对应，供 Web 向导逐步调用。
     */
    public static function install(PDO $pdo, string $driver, string $root, string $adminUser, string $adminPass): array
    {
        self::createTables($pdo, $driver, $root);
        $mig = self::migrateColumns($pdo, $driver);
        $idx = self::ensureIndexes($pdo, $driver);
        return [
            'chars'     => self::seedChars($pdo, $root),
            'surnames'  => self::seedSurnames($pdo, $root),
            'poems'     => self::seedPoems($pdo, $root),
            'articles'  => self::seedArticles($pdo, $root),
            'admin_new' => self::createAdmin($pdo, $adminUser, $adminPass),
            'migrated'  => $mig['added'],
            'mig_failed'=> $mig['failed'],
            'idx_added' => $idx['added'],
            'idx_failed'=> $idx['failed'],
        ];
    }
}
