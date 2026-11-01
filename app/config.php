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
        'sqlite'   => __DIR__ . '/../storage/qiming.sqlite',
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
        // 命理口径（可配置，避免写死单一流派）
        'day_boundary_hour' => 23,   // 子时换日：23 表示 23:00 起算次日
        'wuxing_mode'       => 'ganzhi', // ganzhi=天干+地支本气；canggan=计入藏干
    ],
];
