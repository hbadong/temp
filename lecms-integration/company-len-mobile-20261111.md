# 公司起名「字号字数」手机端显示优化（2026-11-11）

## 一、修复前的问题（375px 实测）

| 现象 | 实测数据 |
|---|---|
| 单选框被撑成巨大圆圈 | `input[type=radio]` 宽 37/83px、高 46px（应为约 16px） |
| 选项文字被挤成竖排 | 「两字字号」折成两行、「三字字号（区分度更高）」折成三行 |
| 两个选项上下错位 | label 高度 49px vs 74px，`align-items:center` 后仍不齐 |
| 避让开关同样变形 | checkbox 变 46px 大方框，说明文字折成三行 |
| 无选中反馈、触摸区域混乱 | 原生 radio 样式与全站雅致表单风格冲突 |

**根因**：`css/style.7.css` 第 295 行 `.company-form select, .company-form input { width:100%; height:46px; border... }` 未排除 `radio/checkbox`，把它们当成文本输入框套上了 46px 高、100% 宽的外观，剩余空间不足以容纳文字，于是全部竖排换行。该规则属于全局污染，本页是唯一使用 `.company-form` 的页面，故在本页表现为控件破版。

## 二、修复内容

### 1. 根治样式污染（全局）
`style.7.css` 改为只对文本类输入框套用外观：
```css
.company-form select,
.company-form input:not([type="radio"]):not([type="checkbox"]) { ... }
```

### 2. 「字号字数」重做为双列可点卡片（`tool/gongsi.html`）
- 两个等宽卡片 `grid-template-columns:1fr 1fr`，主标题 + 短副标题（「简洁好记」/「更不易撞名」），320px 极窄屏也不折行
- 透明 radio 绝对定位铺满整卡 → **点卡片任意位置都能选中**；选中态红框 + 浅红底 + 深红字
- 卡片高 54~60px，触摸目标 ≥44px（符合移动端可点击规范）；`:focus-visible` 焦点环 + `scroll-margin-top:76px`，键盘 Tab 时不被 55px sticky header 遮挡
- `role="radiogroup"` + `aria-labelledby`，屏幕阅读器可读

### 3. 避让开关行
checkbox 恢复 19px 原生尺寸、整行 48px 可点、选中态浅金底；文字一行完整显示。

### 4. 手机端可读性（局部覆盖，不动全站变量）
- 表单字段标签由 `--ink-2`（#939aa8，白底对比度仅 2.76）局部加深为 `#4f4a3f`
- 本页静态说明区 / 结果区 / 推荐区局部重定义 `--ink-2: #5f5748`，正文对比度达标
- 补齐 `label for` / `aria-label` 关联：`#cp-city`、`#cp-form`、`#cp-industry`、`#cp-core`、`#cp-legal`、`#cp-birth`，点标签即可聚焦对应控件

### 5. 配套同步
- `style.7.css` 版本号 `20261025e` → `20261111d`，全站 31 处引用刷新
- 清 `prerender/cache/*.html`（HTML 变更后缓存必须失效，缓存已重建 64 个）
- 双仓库同步：`/var/www/lecms/view/haoiming/` ↔ `lecms-integration/theme/haoiming/`
- 新增 `scripts/verify_cp_len.py`，纳入 `release.sh --verify` 第四道回归与 `RELEASE.md` 清单

## 三、验证结果

| 项目 | 结果 |
|---|---|
| `verify_cp_len.py` 专项 | **42/42 通过**（320 / 375 / 414 / 768 四档视口） |
| 布局 | 零横向溢出；两卡等高、并排不换行；主副标题均单行；整卡触摸区 125~172 × 57~60px |
| 交互 | 真实鼠标点卡片角落 → 选中「三字字号」→ 高亮迁移 → 生成 9 条 → 报告卡逐字详解 3 行、结果字号确为 3 个字 |
| 键盘 / 遮挡 | 空格可切换单选项；焦点不被 sticky header 遮挡；底部固定导航不遮挡「生成公司名称」按钮（真实点击生成 9 条） |
| 全量回归 | `verify_seo` / `verify_m2` / `test_final`(E2E) / `check_mobile` / `verify_company`(37/37) 全过；`release.sh --verify` 四连通过 |
| Lighthouse（gongsi.html） | Performance **93** / SEO **100** / Accessibility **86 → 94**；FCP 2.1s、TBT 0ms、传输 228KiB |
| JS 运行时错误 | 0 |

**截图**：`seo_fixes/cp_len_before_375.png`（修复前）→ `cp_len_final_375_v2.png`（最终）、`cp_len_final_320.png`、`cp_static_375.png`。

## 四、边界与未处理项

- **Accessibility 剩余 2 项**（均非本次控件范围，未改动）：
  - `color-contrast`：剩余 5 处是**全站公共页脚免责声明与页尾推荐链接**，颜色由公共模板/内联样式硬编码 `#8a6b58` / `#939aa8`，改动会影响全部 30 页，需单独评估全站配色。
  - `heading-order`：生成结果报告卡内 `<h4>` 跳级，属既有内容语义层级，与显示效果无关。
- 预览链接的 HTML 有 5 分钟缓存，**查看新效果请强制刷新**（Ctrl/Cmd + Shift + R）。
- 本次仅改 CSS/HTML 与验证脚本，未触及 JS 引擎、字库、sitemap 与预渲染白名单，SEO 能力不受影响。

## 五、变更文件

| 文件 | 改动 |
|---|---|
| `css/style.7.css` | 输入框规则排除 radio/checkbox |
| `tool/gongsi.html` | 卡片控件样式与结构、开关行、对比度与 label 关联、版本号 |
| 全站 30 个 `.htm/.html` | `style.7.css?v=20261111d` |
| `scripts/verify_cp_len.py` | 新增 42 项专项回归 |
| `scripts/release.sh` / `RELEASE.md` | 三连回归 → 四连回归，脚本速查表补齐 |
| `theme/haoiming/**` | 双仓库同步快照 |
| `seo_fixes/cp_len_*.png` | 前后对比截图 |
