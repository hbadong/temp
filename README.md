# 起名网站系统（PHP + MySQL）

一套可独立部署的中文起名站系统：八字排盘 → 五行喜用 → 字库筛选 → 六维打分 → 免费样例 + 付费解锁，
配套 SEO 栏目页、汉字/名字详情页、站内搜索、知识文章与简易后台。

**全部计算基于站内本地规则库完成，不调用任何外部接口或大模型，结果可复现。**

---

## 一、环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | 8.0 以上（开发验证于 8.3.6），需 `pdo_mysql`、`mbstring`、`json` |
| MySQL | 5.7 / 8.0 或 MariaDB 10.3 以上，字符集 `utf8mb4` |
| Web 服务器 | Nginx 或 Apache（需支持 URL 重写） |
| 本地验证 | 也可用 PHP 内置服务器，无需 Apache/Nginx |

PHP 扩展检查：

```bash
php -m | grep -E 'pdo_mysql|mbstring'
```

---

## 二、目录结构

```
qiming/
├── app/
│   ├── Engine/            计算引擎（无外部依赖，可单独复用）
│   │   ├── SolarTerm.php      节气与太阳视黄经（Meeus 算法）
│   │   ├── Bazi.php           四柱排盘、藏干、日主强弱
│   │   ├── Wuxing.php         五行生克、十神
│   │   ├── Kangxi.php         康熙笔画、五格、三才
│   │   ├── Shuli.php          81 数理吉凶表
│   │   ├── Poem.php           诗词出处检索
│   │   ├── NameScorer.php     六维打分模型
│   │   └── NameGenerator.php  候选字筛选与名字组合
│   ├── Controllers/       控制器
│   ├── Views/             服务端模板
│   ├── config.php         集中配置
│   ├── Config.php         配置读取
│   ├── Db.php             PDO 封装（同时支持 MySQL 与 SQLite）
│   ├── Router.php         路由器
│   ├── helpers.php        公共函数
│   └── bootstrap.php      引导文件
├── public/                # 入口、静态资源（样式与脚本在此）                Web 根目录（部署时指向这里）
│   ├── index.php          唯一入口
│   ├── .htaccess          Apache 伪静态与安全响应头
│   ├── robots.txt
│   └── assets/            CSS / JS
├── data/
│   ├── chars.json         字库种子数据
│   ├── surnames.json      姓氏康熙笔画表
│   └── poems.json         已校对诗词出处
├── sql/schema.sql         MySQL 建表脚本
├── bin/
│   ├── install.php        建表 + 导入数据 + 创建后台账号
│   ├── build_data.php     重新生成 data/ 下的种子文件
│   ├── gen_seo.php        批量生成名字详情页（SEO 内容矩阵）
│   └── serve.sh           本地开发服务器
├── deploy/
│   ├── install-ubuntu.sh  Ubuntu/Debian 一键部署脚本
│   ├── nginx.conf.sample  Nginx 站点配置模板
│   ├── apache-qiming.conf / apache-security.conf   容器内 Apache 配置
│   └── docker-entrypoint.sh
├── Dockerfile             容器镜像
├── docker-compose.yml     容器编排（web + MySQL）
├── .env.docker.example    容器环境变量模板
├── tests/
│   ├── engine_test.php    引擎回归测试
│   └── e2e_test.php       HTTP 端到端测试
└── .env.example           配置模板
```

---

## 三、部署方式

三种方式任选其一，按你的服务器情况挑一种即可。

### 方式 A：Docker Compose（推荐，最省事）

适合任何装了 Docker 的机器，不需要手动装 PHP/MySQL/Nginx。

```bash
cp .env.docker.example .env
# 编辑 .env：至少改 QM_DB_PASS、QM_DB_ROOT_PASS、QM_PAY_SIGN_KEY
docker compose up -d --build
```

容器首次启动会自动等待数据库就绪、建表、导入字库、生成 SEO 名字页，然后启动 Apache。
访问 `http://<服务器IP>:8080`（端口由 `.env` 中的 `QM_HTTP_PORT` 控制）。

常用操作：

```bash
docker compose logs -f web          # 查看启动日志
docker compose exec web php bin/gen_seo.php 10   # 补生成 SEO 页面
docker compose down                 # 停止（保留数据）
docker compose down -v              # 停止并删除数据库卷
```

想用 80 端口对外：把 `.env` 中 `QM_HTTP_PORT` 改为 `80`；配 HTTPS 时建议在容器前再放一层
Nginx/Caddy 做反代与证书。

### 方式 B：Ubuntu / Debian 一键脚本

适合原生服务器（阿里云、腾讯云、VPS、宝塔面板外的裸机）。脚本会自动装 Nginx + PHP-FPM + MySQL、
建库建账号、部署代码、导入数据、写 Nginx 配置、设权限并自检。

```bash
sudo bash deploy/install-ubuntu.sh
```

脚本结束时会打印**站点地址、后台账号密码、数据库密码**，请立即记录。
可用环境变量覆盖默认值：

```bash
sudo SITE_DOMAIN=qiming.example.com APP_DIR=/var/www/qiming bash deploy/install-ubuntu.sh
```

| 变量 | 默认 | 说明 |
| --- | --- | --- |
| `APP_DIR` | `/var/www/qiming` | 部署目录 |
| `SITE_DOMAIN` | `_` | 域名，`_` 表示默认站点 |
| `DB_NAME` / `DB_USER` / `DB_PASS` | `qiming` / `qiming` / 随机 | 数据库配置 |
| `ADMIN_PASS` | 随机 | 后台初始密码 |
| `RUN_SEO` | `1` | 是否生成 SEO 名字页 |
| `SKIP_APT` / `SKIP_SERVICE` | `0` | 已装好环境 / 容器内无 systemd 时置 1 |

### 方式 C：手动部署

#### 1. 创建数据库与账号

```sql
CREATE DATABASE qiming DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'qiming'@'localhost' IDENTIFIED BY '请替换为强密码';
GRANT ALL PRIVILEGES ON qiming.* TO 'qiming'@'localhost';
FLUSH PRIVILEGES;
```

#### 2. 配置

```bash
cp .env.example .env
```

编辑 `.env`：

```
QM_DB_DRIVER=mysql
QM_DB_HOST=127.0.0.1
QM_DB_PORT=3306
QM_DB_NAME=qiming
QM_DB_USER=qiming
QM_DB_PASS=请替换为强密码

QM_BASE_URL=                      # 部署在子目录时填写，如 https://example.com/qm
QM_DEBUG=0                        # 生产环境必须为 0
QM_PAY_MODE=mock                  # 接入真实支付后改为 wechat / alipay
QM_PAY_SIGN_KEY=请替换为随机长字符串
```

> 未使用 `.env` 时，配置项回落到 `app/config.php` 中的默认值。

#### 3. 建表并导入数据

```bash
php bin/install.php
```

脚本会建表、导入字库/姓氏表/诗词出处、写入示例文章，并创建后台账号（账号密码在输出中显示）。
重复执行是幂等的；`php bin/install.php --force` 会**清空后重建**，仅限开发环境使用。

#### 4. 生成 SEO 名字页（可选，建议执行）

```bash
php bin/gen_seo.php 10     # 每个姓氏各生成 10 个名字页
```

字库扩充后重跑即可增加页面量。

#### 5. 配置 Web 服务器

把站点根目录指向 `public/`。

**Nginx**：参考 `deploy/nginx.conf.sample`，关键一行是
`try_files $uri $uri/ /index.php?$query_string;`

**Apache**：确认 `AllowOverride All` 且启用 `mod_rewrite`，`public/.htaccess` 已配置好重写规则与安全响应头。

**本地验证**（无需 Nginx/Apache）：

```bash
./bin/serve.sh 8080
# 打开 http://127.0.0.1:8080
```

#### 6. 上线前必须处理

- [ ] `.env` 中 `QM_DEBUG=0`，`QM_PAY_SIGN_KEY` 换为随机长串
- [ ] 修改后台默认密码（当前通过重新写入 `qm_admin` 表实现）
- [ ] 删除或屏蔽 `/pay/mock` 路由（模拟收银台，仅用于演示）
- [ ] 在 `app/Views/layouts/main.php` 页脚替换 ICP 备案号
- [ ] 配置 HTTPS，并将 HTTP 301 跳转到 HTTPS
- [ ] 关闭目录列表（Nginx 默认关闭；Apache 用 `Options -Indexes`）
- [ ] 禁止外网直接访问 `.env`、`sql/`、`data/` 等目录（本项目已把 Web 根限定在 `public/`）

---

## 四、前端与响应式设计

### 设计语言

刻意避开通用 SaaS 落地页那套（大圆角、渐变光斑、胶囊按钮、均匀留白），改用起名行业常见的中式视觉：
**宣纸底 + 墨线框 + 绛红鎏金 + 印章回纹**。

样式集中在 `public/assets/css/style.css`，颜色、圆角、阴影、字体全部用 CSS 变量管理：

| 令牌 | 值 | 用途 |
| --- | --- | --- |
| `--red` | `#9e2b25` | 主色（绛红）：按钮、链接、表头、强调 |
| `--gold` | `#b8860b` | 点缀（鎏金）：付费入口、主视觉金线 |
| `--paper` | `#f7f1e3` | 页面底色（宣纸），叠一层 SVG 噪点做纸纹 |
| `--line` | `#ddd0b6` | 墨线：卡片与表格描边 |
| `--r` | `3px` | 圆角，刻意做小，保持硬朗 |
| `--kai` | 楷体族 | 标题、姓名、干支，中式质感 |
| `--sans` | 系统无衬线 | 正文与表单 |

### 与通用模板的差异

| 维度 | 通用 AI 模板 | 本站做法 |
| --- | --- | --- |
| 主色 | 蓝/绿品牌色 | 绛红 + 鎏金，墨色文字 |
| 圆角 | 14–20px | 2–4px，近直角 |
| 阴影 | 大面积柔和弥散 | 基本不用，靠 1px 墨线分隔 |
| 主视觉 | 渐变 + 径向光斑 | 深墨底 + 上下金线 + 朱红印章 |
| 首屏 | 只有标语和按钮 | **左侧文案 + 右侧起名表单**，进来就能用 |
| 装饰 | 无 | 回纹分隔线、栏目序号（壹贰叁）、印章徽记 |

### 断点

| 断点 | 布局变化 |
| --- | --- |
| ≤1080px | 四栏入口卡变两栏，页头搜索框收窄 |
| ≤860px | 导航收进抽屉，底部出现固定快捷栏，两栏变单栏 |
| ≤560px | 字库四列网格、方案卡片紧凑化、按钮通栏、印章隐藏 |
| ≤400px | 检索表单换行 |

### 出生日期：年 / 月 / 日 三段选择

`app/Views/partials/birth_date.php` 是一个共用组件，首页与各起名栏目页都引用它。
没有用 `<input type="date">`，原因有两个：

1. 原生日期控件的显示格式跟随浏览器语言，英文环境下会显示成 `mm/dd/yyyy`，与中文站观感不符；
2. 起名站用户习惯「年 / 月 / 日」逐项选择。

三段下拉在 `change` 时由 `app.js` 合成隐藏字段 `birth_date`（`YYYY-MM-DD`），
提交前再同步一次。日期天数按年月动态生成（已覆盖闰年：2024-02 为 29 天、2023-02 为 28 天），
不会出现 2 月 30 日这类无效日期。后端接口契约不变，仍只接收 `birth_date`。

### 移动端处理

- 顶部导航在 ≤860px 收进左侧抽屉，点遮罩或按 Esc 关闭；窗口回到桌面宽度自动收起
- 底部固定快捷栏（宝 / 八 / 测 / 知），用 `env(safe-area-inset-bottom)` 适配 iPhone 底部横条
- 首屏表单在手机上改为单列，字段带可见标签，不依赖占位符
- 方案卡片的打分明细在手机上默认折叠，桌面端常驻展开
- 四柱表格在手机上改用 `table-layout:fixed` 等宽列，320px 起无需横向滚动
- 公告条里的「热门字」在 ≤560px 隐藏（与下方字库板块重复，且会挤压首屏）

### 触控目标与字号下限

窄屏下逐元素实测并修正，当前在 320 / 360 / 390px 三档下**过小可点元素为 0 个**：

| 项目 | 处理 |
| --- | --- |
| 可点元素 | 高度 ≥ 44px（导航链接 50px、页脚链接 44px、公告条标签 44px、汉堡按钮 44px） |
| 正文字号 | 卡片描述 ≥ 13.5px，次要标签 ≥ 12px，不出现 10–11px 的正文 |
| 触控热区 | 姓氏格、字块、方案标签均保证最小点击面积 |

### 布局对齐修正

- **服务卡 CTA 对齐**：四张入口卡的描述文字行数不同，会让「立即使用 →」高低错位 22px。
  改为 `.entry-card` 用 flex 纵向布局 + `.go{margin-top:auto}`，链接统一贴底。
- **页脚版权行**：左右两侧都有内容，避免右侧留空；备案号改为配置项 `QM_BEIAN`，留空则不渲染该行。
- 页脚分隔线提亮为 `#4d4034`，在深色底上可见。

### 可访问性

- 表单控件均带 `<label>` 或 `.sr-only` 文本标签；三段日期控件各带 `aria-label`
- 当前栏目导航带 `aria-current="page"`，抽屉按钮带 `aria-expanded` / `aria-controls`
- 焦点样式用 `:focus-visible`，键盘操作可见

### 已验证

- 引擎测试 64 项、端到端测试 47 项全部通过
- 宽度扫描 320–1440px（步长 40，共 29 档）× 6 类页面，无横向溢出
- 触控目标审计：320 / 360 / 390px 下过小可点元素 0 个
- 首屏表单与栏目页表单均已实测提交，四柱结果与预期一致

## 五、后台

| 入口 | 路径 |
| --- | --- |
| 登录 | `/admin/login` |
| 仪表盘 | `/admin/` |
| 订单管理 | `/admin/orders/` |
| 字库管理 | `/admin/chars/` |
| 文章管理 | `/admin/articles/` |
| 搜索词分析 | `/admin/keywords/` |

默认账号在 `bin/install.php` 输出中给出，**登录后请立即修改**。
修改密码：

```bash
php -r 'echo password_hash("新密码", PASSWORD_DEFAULT), "\n";'
# 把输出写入 qm_admin.password_hash
```

---

## 六、算法口径

排盘与评分均可复现，以下口径在代码中集中定义，改动只需改一处。

### 四柱排盘

| 项 | 规则 |
| --- | --- |
| 年柱 | **以立春换年**，不是正月初一。立春时刻按太阳视黄经达 315° 的瞬时计算 |
| 月柱 | 以太阳视黄经每 30° 换月，立春起为寅月 |
| 日柱 | 儒略日数推算，**子时换日**（默认 23:00 起算新一日，可在配置中调整） |
| 时柱 | 五鼠遁（日干推时干） |
| 节气算法 | Meeus 太阳视黄经公式 + 迭代求解，无需外部历法库 |

回归用例（`tests/engine_test.php` 中固化）：

| 公历时间 | 四柱 |
| --- | --- |
| 2024-05-20 10:00 | 甲辰 己巳 甲申 己巳 |
| 2000-01-01 12:00 | 己卯 丙子 戊午 戊午 |
| 1949-10-01 15:00 | 己丑 癸酉 甲子 壬申 |
| 2024-02-04 12:00（未过立春） | 癸卯 乙丑 戊戌 戊午 |
| 2024-02-04 20:00（已过立春） | 甲辰 丙寅 戊戌 壬戌 |

### 五行与喜用

- 天干、地支、藏干分别计入五行统计，权重口径在 `app/config.php` 的 `wuxing_mode` 中设定。
- 日主强弱为**简化模型**：按十神同类（比劫 + 印星）与异类（食伤 + 财星 + 官杀）配比，叠加月令加权，输出偏强 / 偏弱 / 均衡及喜用、忌神。
- 生肖宜忌按三合、六合为喜，六冲为忌推导（民俗参考，非命理结论）。

### 笔画与五格

- 字库只收录**简繁同形**的常用取名用字，因此康熙笔画 = 简体笔画 + 部首修正（艹 +3、氵 +1、钅 +3），可逐字核验。
- 姓氏笔画单独存放于 `qm_surname` 表（简繁同形者同口径，简繁异形者取繁体字形的康熙笔画）。
- 五格按单姓/复姓 × 单名/双名分四种公式计算；三才取天格、人格、地格的五行关系。
- 81 数理采用「超过 81 者减 80」的通行规则（例：82 → 2），吉凶表为 35 吉 / 46 凶版本。

> ⚠️ 81 数理与康熙笔画在不同出版物间存在版本差异。本项目把口径写死在代码与数据表中，
> 保证站内自洽；若你的业务要求与某特定出版物一致，改 `app/Engine/Shuli.php` 与 `qm_char.kangxi_strokes` 即可。

### 六维打分

| 维度 | 权重 | 说明 |
| --- | --- | --- |
| 音韵 | 15% | 声调起伏、相邻声母是否重复、与姓氏是否同音 |
| 字义 | 20% | 是否有释义、能否溯源到诗词出处 |
| 五行 | 25% | 是否补喜用、是否补八字所缺、两字之间相生还是相克 |
| 五格 | 20% | 人格/地格/总格吉凶、三才配置 |
| 生肖 | 10% | 生肖宜忌五行 |
| 字形 | 10% | 笔画是否均衡、是否生僻、部首是否重复 |

权重集中在 `NameScorer::WEIGHTS`，可整体替换。数据不足的维度自动跳过并按剩余权重归一，不会用 0 分拉低总分。

---

## 七、接口契约

所有接口返回统一 JSON：成功 `{"code":200,...}`，失败 `{"code":0,"msg":"..."}`（校验类错误返回 419）。

| 方法 | 路径 | 入参 | 说明 |
| --- | --- | --- | --- |
| POST | `/api/qiming` | `_csrf`、`scene`、`surname`、`sex`、`birth_date`、`birth_hour`、`birth_place`、`name_length`、`fixed_chars`、`given_name` | 起名/姓名测试，返回 `order_no` 与 `redirect` |
| POST | `/api/pay/qrcode` | `order_no`、`channel` | 返回 `pay_url`、`amount`、`mode` |
| GET | `/api/pay/status/{order_no}` | — | `{"code":0,"msg":"支付未完成"}` 或 `{"code":1,"url":"..."}` |
| POST | `/api/pay/mock-confirm` | `order_no`、`sign`、`channel` | 模拟支付确认（演示用） |
| POST | `/api/pay/notify` | `order_no`、`sign`、`channel` | 真实网关异步通知入口（预留，需验签） |

`scene` 取值：`bbqm` 宝宝起名、`bzqm` 八字起名、`zyqm` 周易起名、`xmpd` 姓名测试。

**签名**：`sign = HMAC-SHA256(order_no + "|" + amount, QM_PAY_SIGN_KEY)`，服务端用 `hash_equals` 时序安全比较。

---

## 八、数据表

| 表 | 用途 |
| --- | --- |
| `qm_char` | 字库：拼音、简体/康熙笔画、五行、部首、性别倾向、字义 |
| `qm_surname` | 姓氏康熙笔画表（五格计算依赖） |
| `qm_poem` | 诗词出处（仅收录已校对条目） |
| `qm_order` | 订单：排盘快照、免费样例、完整方案、支付状态 |
| `qm_name` | 名字详情页（SEO 内容矩阵） |
| `qm_char_page` | 汉字详情页扩展内容 |
| `qm_article` | 起名知识文章 |
| `qm_search_log` | 站内搜索关键词（长尾挖掘） |
| `qm_admin` | 后台账号 |

---

## 九、接入真实支付

当前 `QM_PAY_MODE=mock` 走本地模拟收银台。接入微信/支付宝时：

1. 在 `ResultController::qrcode()` 的 `else` 分支中调用网关下单接口，把返回的二维码地址或收银台地址作为 `pay_url` 返回。前端已按此约定渲染。
2. 网关异步通知地址填 `/api/pay/notify`，在 `notify()` 中把验签替换为网关官方验签逻辑，验签通过后调用 `markPaid()`。
3. 关闭模拟路由：删除 `public/index.php` 中 `/pay/mock/{order_no}` 与 `/api/pay/mock-confirm` 两行。
4. 结果页已内置 5 秒短轮询兜底（`public/assets/js/app.js`），即使回调延迟，用户也能在支付后自动看到解锁结果。

---

## 十、运行测试

```bash
php tests/engine_test.php     # 引擎回归：排盘、十神、数理、五格、打分、生成（64 项）

# 端到端测试需要一个可访问的站点，参数是站点根地址
./bin/serve.sh 8080           # 本地开发服务器
php tests/e2e_test.php http://127.0.0.1:8080

# 或直接测已部署的线上站点
php tests/e2e_test.php http://127.0.0.1
php tests/e2e_test.php https://你的域名
```

部署后建议跑一遍端到端测试，它会覆盖首页、四个业务栏目、起名提交、结果页、支付与解锁、
SEO 页面、sitemap、后台登录等 47 个检查点。

---

## 十一、扩展指引

**扩充字库**：编辑 `bin/build_data.php` 中的字表后执行

```bash
php bin/build_data.php && php bin/install.php && php bin/gen_seo.php 10
```

新增简繁不同形的字时，必须按繁体字形单独校订康熙笔画，不能沿用「简体 + 部首修正」的推算规则。
`NameGenerator::generate()` 中候选池上限（默认 110）决定组合规模，字库扩大后可适当调高，注意组合数按平方增长。

**调整打分**：改 `NameScorer::WEIGHTS` 与对应维度方法；权重总和不必为 1，程序会按有效维度归一。

**替换前端**：视图在 `app/Views/`，纯服务端渲染，无前端框架依赖。

---

## 十二、已知限制与免责

- 排盘支持 1900 年以后；出生地仅作记录，**未做真太阳时校正**，按北京时间排盘。
- 日主强弱为简化模型，非专业命理结论；生肖宜忌、81 数理、五格剖象均属民俗文化参考。
- 字库为种子数据（123 个常用取名用字、127 条姓氏、33 条诗词出处），覆盖常见起名场景；
  生产使用建议扩充字库，扩充后 `gen_seo.php` 可显著提升内容页量。
- 诗词出处只输出已校对库中确实含该字的条目；用字未收录时在结果中明确标注，不以估算值代替。
- 未内置验证码与频率限制，公开上线前建议在 `/api/qiming` 前加一层限流（Nginx `limit_req` 或应用层计数）。
