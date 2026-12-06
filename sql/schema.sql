-- ============================================================
-- 起名网站系统 · MySQL 表结构（生产环境用）
-- 字符集统一 utf8mb4，引擎 InnoDB
-- ============================================================
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 字库：起名候选字与属性
CREATE TABLE IF NOT EXISTS `qm_char` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `char`           VARCHAR(4)   NOT NULL COMMENT '汉字',
  `pinyin`         VARCHAR(32)  NOT NULL DEFAULT '' COMMENT '带声调拼音',
  `strokes`        TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '简体笔画',
  `kangxi_strokes` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '康熙笔画',
  `wuxing`         ENUM('金','木','水','火','土') NOT NULL DEFAULT '土',
  `radical`        VARCHAR(8)   NOT NULL DEFAULT '' COMMENT '部首',
  `radical_key`    VARCHAR(12)  NOT NULL DEFAULT '' COMMENT '部首类型标识',
  `gender`         ENUM('m','f','u') NOT NULL DEFAULT 'u' COMMENT '性别倾向',
  `is_common`      TINYINT NOT NULL DEFAULT 1 COMMENT '是否常用字',
  `meaning`        VARCHAR(500) NOT NULL DEFAULT '' COMMENT '字义',
  `wuxing_method`  VARCHAR(16)  NOT NULL DEFAULT 'radical' COMMENT '五行判定方法',
  `freq`           INT UNSIGNED NOT NULL DEFAULT 1 COMMENT '人名使用热度权重，用于重名估算',
  `imagery`        VARCHAR(16)  NOT NULL DEFAULT '' COMMENT '意象分类：自然/品格/器物/虚词',
  `polarity`       VARCHAR(8)   NOT NULL DEFAULT 'neutral' COMMENT '褒贬：positive/neutral/negative',
  `is_trendy`      TINYINT NOT NULL DEFAULT 0 COMMENT '是否网红高频字',
  `structure`      VARCHAR(8)   NOT NULL DEFAULT '' COMMENT '字形结构：上下/左右/独体/包围',
  `semantic`       VARCHAR(8)   NOT NULL DEFAULT '' COMMENT '语义域：天象/水文/草木/山石/时令/德行/才学/宫室/姿容/人伦/玉石/金器/织物/舟车',
  `tone`           VARCHAR(4)   NOT NULL DEFAULT '中' COMMENT '气质：柔/刚/中',
  `era`            VARCHAR(8)   NOT NULL DEFAULT 'classic' COMMENT '时代感：classic/modern/dated',
  `status`         TINYINT NOT NULL DEFAULT 1,
  `created_at`     DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_char` (`char`),
  KEY `idx_wx_gender` (`wuxing`, `gender`),
  KEY `idx_common` (`is_common`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='起名字库';

-- 诗词出处库（仅收录已校对条目）
CREATE TABLE IF NOT EXISTS `qm_poem` (
  `id`     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `char`   VARCHAR(4)   NOT NULL,
  `line`   VARCHAR(200) NOT NULL,
  `source` VARCHAR(120) NOT NULL,
  `author` VARCHAR(60)  NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_char` (`char`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='诗词出处';

-- 订单
CREATE TABLE IF NOT EXISTS `qm_order` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_no`    CHAR(20)  NOT NULL COMMENT '不可枚举订单号',
  `scene`       VARCHAR(16) NOT NULL DEFAULT 'bbqm',
  `surname`     VARCHAR(8)  NOT NULL,
  `sex`         TINYINT     NOT NULL DEFAULT 1,
  `birth_time`  DATETIME    NOT NULL,
  `birth_place` VARCHAR(64) NOT NULL DEFAULT '',
  `amount`      DECIMAL(8,2) NOT NULL DEFAULT 9.90,
  `status`      TINYINT     NOT NULL DEFAULT 0 COMMENT '0待支付 1已支付 2已关闭',
  `pay_channel` VARCHAR(16) NOT NULL DEFAULT '',
  `paid_at`     DATETIME    NULL,
  `bazi_json`   MEDIUMTEXT  NULL COMMENT '排盘快照',
  `free_json`   MEDIUMTEXT  NULL COMMENT '免费样例',
  `paid_json`   MEDIUMTEXT  NULL COMMENT '完整方案（支付后生成）',
  `ip`          VARCHAR(45) NOT NULL DEFAULT '',
  `ua`          VARCHAR(255) NOT NULL DEFAULT '',
  `created_at`  DATETIME NOT NULL,
  `updated_at`  DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_no` (`order_no`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='起名订单';

-- 名字详情页（SEO 用，可预生成）
CREATE TABLE IF NOT EXISTS `qm_name` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(12) NOT NULL,
  `surname`    VARCHAR(4)  NOT NULL DEFAULT '',
  `pinyin`     VARCHAR(48) NOT NULL DEFAULT '',
  `gender`     ENUM('m','f','u') NOT NULL DEFAULT 'u',
  `wuxing`     VARCHAR(16) NOT NULL DEFAULT '',
  `score`      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `culture`    TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '文化分（音形义）',
  `metaphysics` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '命理分（五行五格生肖）',
  `tags`       VARCHAR(160) NOT NULL DEFAULT '',
  `summary`    VARCHAR(500) NOT NULL DEFAULT '',
  `content`    MEDIUMTEXT NULL,
  `views`      INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`),
  KEY `idx_surname` (`surname`, `score` DESC, `id`, `name`, `wuxing`),
  KEY `idx_gender` (`gender`, `score` DESC, `id`, `name`, `wuxing`),
  KEY `idx_rel` (`score` DESC, `id`, `name`, `gender`, `wuxing`),
  KEY `idx_tags` (`tags`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='名字详情页';

-- 汉字详情页
CREATE TABLE IF NOT EXISTS `qm_char_page` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `char`       VARCHAR(4) NOT NULL,
  `title`      VARCHAR(160) NOT NULL DEFAULT '',
  `content`    MEDIUMTEXT NULL,
  `views`      INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_char` (`char`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='汉字详情页';

-- 知识文章
CREATE TABLE IF NOT EXISTS `qm_article` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`       VARCHAR(64)  NOT NULL,
  `title`      VARCHAR(160) NOT NULL,
  `category`   VARCHAR(32)  NOT NULL DEFAULT 'zhishi',
  `summary`    VARCHAR(300) NOT NULL DEFAULT '',
  `content`    MEDIUMTEXT NULL,
  `views`      INT UNSIGNED NOT NULL DEFAULT 0,
  `status`     TINYINT NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`),
  KEY `idx_cat` (`category`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='起名知识';

-- 搜索日志（长尾词挖掘）
CREATE TABLE IF NOT EXISTS `qm_search_log` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `keyword`    VARCHAR(64) NOT NULL,
  `ip`         VARCHAR(45) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_kw` (`keyword`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='站内搜索日志';

-- 后台账号
CREATE TABLE IF NOT EXISTS `qm_admin` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(32)  NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `last_login_at` DATETIME NULL,
  `created_at`    DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='后台账号';

-- 姓氏康熙笔画表（五格数理需要姓氏笔画；简繁同形者与字库同口径）
CREATE TABLE IF NOT EXISTS `qm_surname` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `surname`    VARCHAR(8)  NOT NULL,
  `pinyin`     VARCHAR(32) NOT NULL DEFAULT '',
  `type`       TINYINT NOT NULL DEFAULT 1 COMMENT '1单姓 2复姓',
  `strokes`    VARCHAR(16) NOT NULL DEFAULT '' COMMENT '康熙笔画，复姓为「a,b」',
  `origin`     VARCHAR(500) NOT NULL DEFAULT '' COMMENT '姓氏源流',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_surname` (`surname`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='姓氏笔画表';
