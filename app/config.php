<?php
/**
 * 全局配置。所有可调项集中在此，便于部署时通过环境变量覆盖。
 */
return [
    'db' => [
        'driver'   => getenv('QM_DB_DRIVER') ?: 'mysql',
        'host'     => getenv('QM_DB_HOST') ?: '127.0.0.1',
        'port'     => (int) (getenv('QM_DB_PORT') ?: 3306),
        'database' => getenv('QM_DB_NAME') ?: 'qiming',
        'username' => getenv('QM_DB_USER') ?: 'root',
        'password' => getenv('QM_DB_PASS') ?: '',
        'charset'  => 'utf8mb4',
        // 连接排序规则必须与库表一致。DSN 的 charset 只发 SET NAMES utf8mb4，
        // 排序规则会落回服务端默认值（MySQL 8 是 utf8mb4_0900_ai_ci，MariaDB 是
        // utf8mb4_general_ci），与 utf8mb4_unicode_ci 的库表混用时，排序、去重、
        // LIKE 的结果可能不一致。
        'collation' => getenv('QM_DB_COLLATION') ?: 'utf8mb4_unicode_ci',
        // 允许用 QM_SQLITE 指向本地磁盘：库放在网络盘（NFS）上时，随机页读延迟会拖垮整站响应
        'sqlite'   => getenv('QM_SQLITE') ?: __DIR__ . '/../storage/qiming.sqlite',
    ],
    'app' => [
        'name'       => '起名网',
        'slogan'     => '只为一个好名字',
        'base_url'   => rtrim(getenv('QM_BASE_URL') ?: '', '/'),
        'timezone'   => 'Asia/Shanghai',
        'debug'      => (bool) (getenv('QM_DEBUG') !== '0'),
        // 计费与展示口径
        'price'      => '9.90',
        'free_sample'=> 4,      // 免费展示的样例名数量
        'paid_total' => 100,    // 付费解锁的完整方案数量
        // 支付通道：mock=本地模拟；wechat/alipay 需接入真实网关
        // 页脚备案号：留空则不显示该行（演示环境保持干净）
        'beian'      => getenv('QM_BEIAN') ?: '',
        'pay_mode'   => getenv('QM_PAY_MODE') ?: 'mock',
        'pay_sign_key' => getenv('QM_PAY_SIGN_KEY') ?: 'change-me-in-production',
        // 整页输出缓存：内容页在 TTL 内不变，命中时不进路由、不建数据库连接。
        // 私有与接口路径（/admin、/api、/pay、/jieguo，以及含 /search 的路径）永不走缓存。
        // 内容重新生成或后台保存文章后会整体失效，见 PageCache::flush()。
        'page_cache'      => (getenv('QM_PAGE_CACHE') ?: '0') !== '0',
        'page_cache_ttl'  => (int) (getenv('QM_PAGE_CACHE_TTL') ?: 600),
        // 命理口径（可配置，避免写死单一流派）
        'day_boundary_hour' => 23,   // 子时换日：23 表示 23:00 起算次日
        'wuxing_mode'       => 'ganzhi', // ganzhi=天干+地支本气；canggan=计入藏干
    ],
];
