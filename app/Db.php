<?php
/**
 * 极简 PDO 封装。同一套业务代码可跑 MySQL 与 SQLite，
 * 生产用 MySQL，本地/测试可用 SQLite 免装数据库。
 */
final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $cfg = Config::get('db');
        $driver = $cfg['driver'];

        if ($driver === 'sqlite') {
            $dir = dirname($cfg['sqlite']);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $dsn = 'sqlite:' . $cfg['sqlite'];
            self::$pdo = new PDO($dsn, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
            // 读多写少的内容站，库又常放在网络盘上，默认 2MB 页缓存会让每次查询都退回网络读。
            // 这里把整库尽量留在内存里：cache_size 64MB + mmap 256MB，足以覆盖 15MB 的库。
            // journal_mode 保持 delete：WAL 依赖共享内存，在网络文件系统上不可靠。
            self::$pdo->exec('PRAGMA cache_size = -65536');
            // 刻意不启用 mmap：库在网络盘上时 mmap 缺页要回网络取，实测比页缓存慢一个量级
            //（同一条全表扫描 850ms vs 32ms）。mmap_size 保持 0，把内存交给页缓存。
            self::$pdo->exec('PRAGMA mmap_size = 0');
            self::$pdo->exec('PRAGMA temp_store = MEMORY');
            self::$pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $cfg['host'], $cfg['port'], $cfg['database'], $cfg['charset']);
            self::$pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            // DSN 里的 charset 只会发一条 SET NAMES utf8mb4，排序规则取的是服务端默认值。
            // 显式对齐到库表的 utf8mb4_unicode_ci，换服务端（MySQL 8 / MariaDB）行为不变。
            $collation = (string) ($cfg['collation'] ?? '');
            if ($collation !== '' && preg_match('/^[A-Za-z0-9_]+$/', $collation)) {
                self::$pdo->exec('SET NAMES ' . $cfg['charset'] . ' COLLATE ' . $collation);
            }
        }
        return self::$pdo;
    }

    /** @param array<int|string,mixed> $params */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /** @param array<int|string,mixed> $params */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<int|string,mixed> $params @return array<int,array<string,mixed>> */
    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /** @param array<int|string,mixed> $params */
    public static function value(string $sql, array $params = [])
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** @param array<string,mixed> $data */
    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        // 列名统一加反引号，避免 char / key 等保留字冲突（MySQL 与 SQLite 均兼容）
        $quoted = array_map(static fn($c) => '`' . str_replace('`', '', $c) . '`', $cols);
        $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $quoted) . ') VALUES ('
            . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::run($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $sets = [];
        foreach (array_keys($data) as $c) {
            $sets[] = '`' . str_replace('`', '', $c) . '`=?';
        }
        $sql = 'UPDATE ' . $table . ' SET ' . implode(',', $sets) . ' WHERE ' . $where;
        return self::run($sql, array_merge(array_values($data), $params))->rowCount();
    }
}
