<?php
/** 配置读取（点号路径，如 Config::get('db.host')） */
final class Config
{
    private static ?array $data = null;

    public static function all(): array
    {
        if (self::$data === null) {
            self::$data = require __DIR__ . '/config.php';
        }
        return self::$data;
    }

    public static function get(string $path, $default = null)
    {
        $node = self::all();
        foreach (explode('.', $path) as $seg) {
            if (!is_array($node) || !array_key_exists($seg, $node)) {
                return $default;
            }
            $node = $node[$seg];
        }
        return $node;
    }
}
