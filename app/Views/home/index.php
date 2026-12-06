<?php
/** 从「热门姓氏」点进来时预填姓氏 */
$preSurname = isset($_GET['surname']) ? trim((string) $_GET['surname']) : '';
$preSurname = preg_replace('/[^\x{4e00}-\x{9fa5}]/u', '', $preSurname);
$preSurname = mb_substr((string) $preSurname, 0, 2);
$price = (float) app('price');
?>

<section class="hero">
  <div class="hero-copy">
    <div class="hero-top">
      <span class="eyebrow">节气排盘 · 五行喜用 · 康熙笔画</span>
      <span class="seal-badge">起名</span>
    </div>
    <h1>用规则算得清的名字<br>才讲得清好在哪</h1>
    <p>八字排盘按立春换年、节气换月推四柱，五行喜用按十神配比估算，
       候选字取自本地字库并逐字给出康熙笔画与五行依据。</p>
    <ul class="hero-points">
      <li>八维打分，逐项可查</li>
      <li>诗词出处溯源</li>
      <li>免注册、不收手机号</li>
      <li>算法口径与数据来源全部公开</li>
    </ul>
  </div>

  <div class="hero-panel">
    <div class="scene-tabs" role="tablist" aria-label="选择起名方式">
      <?php foreach ([
          'bbqm' => '宝宝起名', 'bzqm' => '八字起名',
          'zyqm' => '周易起名', 'xmpd' => '姓名测试',
      ] as $key => $label): ?>
        <button type="button" role="tab" class="scene-tab<?= $key === 'bbqm' ? ' active' : '' ?>"
                data-scene="<?= e($key) ?>" aria-selected="<?= $key === 'bbqm' ? 'true' : 'false' ?>"><?= e($label) ?></button>
      <?php endforeach; ?>
    </div>

    <form id="qiming-form" class="hero-form" action="<?= e(url('api/qiming')) ?>" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="scene" id="hf-scene" value="bbqm">
      <input type="hidden" name="name_length" value="2">

      <div class="hf-row">
        <div class="hf-field">
          <label class="hf-label" for="hf-surname">姓氏</label>
          <input id="hf-surname" type="text" name="surname" maxlength="4"
                 value="<?= e($preSurname) ?>" placeholder="如 李" required>
        </div>
        <div style="width:86px;flex-shrink:0">
          <label class="hf-label" for="hf-sex">性别</label>
          <select id="hf-sex" name="sex">
            <option value="1">男</option>
            <option value="0">女</option>
          </select>
        </div>
      </div>

      <div class="hf-row hf-only-test" hidden>
        <div class="hf-field">
          <label class="hf-label" for="hf-given">待测名字</label>
          <input id="hf-given" type="text" name="given_name" maxlength="4" placeholder="如 子涵">
        </div>
      </div>

      <div class="hf-row">
        <div class="hf-field">
          <label class="hf-label">出生日期（公历）</label>
          <?php $bd_prefix = 'hf-'; include __DIR__ . '/../partials/birth_date.php'; unset($bd_prefix); ?>
        </div>
      </div>

      <div class="hf-row">
        <div class="hf-field">
          <label class="hf-label" for="hf-hour">出生时辰</label>
          <select id="hf-hour" name="birth_hour" required>
            <option value="">请选择</option>
            <?php foreach ([
                '0' => '00:00–00:59 子时', '1' => '01:00–02:59 丑时', '3' => '03:00–04:59 寅时',
                '5' => '05:00–06:59 卯时', '7' => '07:00–08:59 辰时', '9' => '09:00–10:59 巳时',
                '11' => '11:00–12:59 午时', '13' => '13:00–14:59 未时', '15' => '15:00–16:59 申时',
                '17' => '17:00–18:59 酉时', '19' => '19:00–20:59 戌时', '21' => '21:00–22:59 亥时',
            ] as $v => $label): ?>
              <option value="<?= e($v) ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <button type="submit" class="btn btn-gold btn-block" id="hf-submit">立即起名</button>
      <p id="form-tip" class="hf-err"></p>
      <p class="hf-tip">免费看 4 组方案 · 解锁全部 ¥<?= e(number_format($price, 2)) ?></p>
    </form>
  </div>
</section>

<section class="card almanac-card">
  <div class="almanac">
    <div class="alm-row">
      <div class="alm-item">
        <b><?= e($today['lunar']['text']) ?></b>
        <span>农历 <?= e($today['lunar']['ganzhi_year']) ?>年</span>
      </div>
      <div class="alm-item">
        <b><?= e($today['day_ganzhi']) ?></b>
        <span>今日干支</span>
      </div>
      <div class="alm-item">
        <b><?= e($today['shengxiao']) ?></b>
        <span>生肖</span>
      </div>
      <div class="alm-item">
        <b><?= e($today['jianchu']) ?>日</b>
        <span>建除十二神</span>
      </div>
      <div class="alm-item">
        <b><?= e($today['term_now']) ?> → <?= e($today['term_next']) ?></b>
        <span>节气</span>
      </div>
    </div>

    <div class="alm-detail">
      <span><i>冲煞</i><b><?= e($today['chong']) ?></b></span>
      <span><i>喜神方位</i><b><?= e($today['xixi']) ?></b></span>
      <span><i>日主</i><b><?= e($today['day_master']) ?>（<?= e($today['day_master_wx']) ?>）</b></span>
      <span><i>建除含义</i><b><?= e($today['jianchu_desc']) ?></b></span>
      <?php if (!empty($today['good_hours'])): ?>
        <span><i>当日吉时</i><b><?= e(implode(' / ', array_column(array_slice($today['good_hours'], 0, 4), 'zhi'))) ?>时</b></span>
      <?php endif; ?>
    </div>

    <p class="alm-note">
      字库已收录 <b><?= (int) $stats['chars'] ?></b> 个起名字、<b><?= (int) $stats['surnames'] ?></b> 个姓氏、
      <b><?= (int) $stats['poems'] ?></b> 条诗词出处、<b><?= (int) $stats['names'] ?></b> 个名字解析页；
      黄历与排盘共用同一套算法引擎。
    </p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">壹</span>
    <h2>起名服务</h2>
  </div>
  <div class="grid grid-4">
    <?php foreach ([
        ['qiming/baobao/', '宝', '宝宝起名', '按生辰八字与喜用五行筛选用字，免费看 4 组完整方案'],
        ['qiming/bazi/',   '八', '八字起名', '先排四柱，再按日主强弱确定喜用神，缺什么补什么'],
        ['qiming/zhouyi/', '易', '周易起名', '以《周易》取名的传统思路为参照，兼顾音形义'],
        ['ceshi/xingming/', '测', '姓名测试', '八维打分模型，逐项给出评分依据'],
    ] as $c): ?>
      <a class="entry-card" href="<?= e(url($c[0])) ?>">
        <span class="ico"><?= e($c[1]) ?></span>
        <h3><?= e($c[2]) ?></h3>
        <p><?= e($c[3]) ?></p>
        <span class="go">立即使用 →</span>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">贰</span>
    <h2>热门推荐</h2>
    <a class="more" href="<?= e(url('search/')) ?>">查字库 →</a>
  </div>
  <div class="grid grid-2 hot-grid">
    <div class="card">
      <div class="card-head"><h3>热门姓氏起名</h3><span class="muted" style="font-size:12px">点击直达表单</span></div>
      <div class="card-body">
        <div class="surname-grid">
          <?php foreach ($hotSurnames as $sn): ?>
            <a href="<?= e(url('xingshi/' . rawurlencode($sn) . '/')) ?>"><?= e($sn) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h3>高分好名参考</h3><span class="muted" style="font-size:12px">按模型评分排序</span></div>
      <div class="card-body">
        <div class="hotname-list">
          <?php foreach (array_slice($hotNames, 0, 6) as $n): ?>
            <a class="hotname" href="<?= e(url('mingzi/' . (int) $n['id'] . '/')) ?>">
              <b><?= e($n['name']) ?></b>
              <span class="hn-py"><?= e($n['pinyin']) ?></span>
              <span class="hn-wx"><?= e($n['wuxing']) ?></span>
              <span class="hn-score"><?= (int) $n['score'] ?>分</span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">叁</span>
    <h2>解锁方案</h2>
  </div>
  <div class="grid grid-2 price-grid">
    <div class="price-card">
      <div class="pc-head">免费试用</div>
      <div class="pc-price"><em>¥0</em></div>
      <ul class="pc-list">
        <li>4 组完整名字方案</li>
        <li>四柱排盘与五行分布</li>
        <li>免注册、不限次数</li>
      </ul>
      <a class="btn btn-outline btn-block" href="<?= e(url('qiming/baobao/')) ?>">免费试算</a>
    </div>
    <div class="price-card featured">
      <div class="pc-head">全部解锁</div>
      <div class="pc-price"><em>¥<?= e(number_format($price, 2)) ?></em><small>单次订单</small></div>
      <ul class="pc-list">
        <li>全部候选方案与排序依据</li>
        <li>八维打分明细（音韵 / 字义 / 搭配 / 独特 / 五行 / 五格 / 生肖 / 字形）</li>
        <li>每个字的康熙笔画与五行归属</li>
        <li>诗词出处与寓意解析</li>
      </ul>
      <a class="btn btn-gold btn-block" href="<?= e(url('qiming/baobao/')) ?>">开始起名</a>
    </div>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">肆</span>
    <h2>名字是怎么算出来的</h2>
  </div>
  <div class="card">
    <div class="model-grid">
      <?php foreach ([
          ['四柱排盘', '年柱以立春换年，月柱按太阳黄经每 30° 换月，日柱由儒略日推算，时柱按五鼠遁。'],
          ['五行喜用', '统计四柱天干地支的五行分布与十神关系，估算日主强弱，得出喜用与忌讳。'],
          ['康熙笔画', '以康熙字典笔画为准，简体字按部首规则修正（如 艹+3、氵+1、钅+3）。'],
          ['五格数理', '按天格、人格、地格、外格、总格计算，超过 80 的数按减 80 规则归一。'],
          ['音韵搭配', '校验声母韵母的重复与拗口组合，避免同音叠字与不良谐音。'],
          ['诗词出处', '从本地诗词库中检索候选字的出处，给出典籍来源与释义。'],
      ] as $m): ?>
        <div class="model-item">
          <b><?= e($m[0]) ?></b>
          <p><?= e($m[1]) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">伍</span>
    <h2>依据与边界</h2>
    <a class="more" href="<?= e(url('about/')) ?>">方法与数据 →</a>
  </div>
  <div class="card">
    <div class="model-grid">
      <?php foreach ([
          ['数据来源可查', '字音取自 Unicode Unihan 数据库，简体笔画取自 cnchar 开源字库，两个源都做过逐字比对；诗词出处逐句校对后录入，不收录无法核实的条目。'],
          ['算法口径固定', '排盘按立春换年、太阳黄经每 30° 换月、儒略日推日柱；节气用 Meeus 太阳视黄经公式，不依赖任何外部历法库。'],
          ['结果可复现', '同一组输入永远得到同一组结果；八维评分权重逐项公开，每个名字的用字依据在结果页展开。'],
          ['两类分数分开', '文化分（音韵·字义·搭配·独特·字形）你可以自己判断；命理分（五行·五格·生肖）属民俗参考。两者不混成一个数字。'],
      ] as $m): ?>
        <div class="model-item">
          <b><?= e($m[0]) ?></b>
          <p><?= e($m[1]) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="muted" style="margin-top:12px">完整的算法口径、数据来源与能力边界，见 <a href="<?= e(url('about/')) ?>">关于本站 · 方法与数据</a>。</p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">陆</span>
    <h2>起名常用字</h2>
    <a class="more" href="<?= e(url('search/')) ?>">全部字库 →</a>
  </div>
  <div class="chips">
    <?php foreach ($chars as $c): ?>
      <a class="char-chip" href="<?= e(url('zi/' . rawurlencode($c['char']) . '/')) ?>">
        <b><?= e($c['char']) ?></b>
        <span><?= e($c['pinyin']) ?></span>
        <span><?= e($c['wuxing']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">柒</span>
    <h2>起名知识</h2>
    <a class="more" href="<?= e(url('zhishi/')) ?>">全部文章 →</a>
  </div>
  <div class="grid grid-2">
    <?php foreach ($articles as $a): ?>
      <a class="entry-card" href="<?= e(url('zhishi/' . rawurlencode($a['slug']) . '/')) ?>">
        <h3><?= e($a['title']) ?></h3>
        <p><?= e($a['summary']) ?></p>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">捌</span>
    <h2>分类索引</h2>
  </div>
  <div class="entry-grid">
    <?php foreach ([
        ['zidian/',    '汉字大全', '按五行 / 部首 / 笔画 / 拼音 / 结构五种维度查起名用字'],
        ['zidian/juhe/', '用字聚合索引', '全部收录字按拼音首字母铺开，一页检索'],
        ['tag/',       '标签聚合', '按语义域、气质与名字标签交叉索引字与名字'],
        ['xiaoming/',  '小名乳名', '叠字、小X、阿X三种构词方式，只求叫起来顺口'],
        ['wangming/',  '网名', '修饰字加意象字，求辨识度不求寓意'],
        ['youximing/', '游戏名', '刚健意象双字与「单字+后缀」结构'],
        ['chongwuming/', '宠物名', '叠字与轻盈意象双字'],
        ['yingwenming/', '英文名', '8822 个英文名，按首字母与性别筛选'],
        ['yingwenming/pinyin/', '拼音署名', '护照、机票、签证、论文署名的四种写法'],
        ['gongsi/',    '公司起名', '字号+行业词+组织形式，按 16 个行业分面'],
        ['dianpu/',    '店铺起名', '字号+业态后缀，按 16 个行业分面'],
        ['pinpai/',    '品牌起名', '两字字号，取字限定在大气语义域'],
        ['shangbiao/', '商标起名', '尼斯分类 45 个类别 + 显著性规则'],
        ['xingshi/',   '姓氏大全', '姓氏笔画、拼音与源流，直达该姓高分名字'],
        ['shici/',     '诗词起名', '诗经、楚辞、唐诗、宋词等逐句核验的起名出处'],
        ['shengxiao/', '生肖起名', '十二生肖宜用字根与忌用字根，附对应部首用字'],
        ['wuxing/',    '五行起名', '金木水火土用字分类与补五行的判断方法'],
        ['paihang/',   '名字排行榜', '按综合、性别、五行维度的高分名字榜单'],
    ] as $m): ?>
      <a class="entry-card" href="<?= e(url($m[0])) ?>">
        <h3 style="margin-bottom:2px"><?= e($m[1]) ?></h3>
        <p class="muted"><?= e($m[2]) ?></p>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">玖</span>
    <h2>常见问题</h2>
  </div>
  <div class="faq">
    <?php foreach ([
        ['起名结果是怎么生成的？', '由本站内置的字库与规则算法计算得出：先排四柱定五行喜用，再从字库中筛选符合喜用、笔画、音韵要求的字，按八维模型（音韵、字义、搭配、独特、五行、五格、生肖、字形）打分排序。其中「搭配」维度专门判断两字语义域是否相承、气质与性别倾向是否一致，用来避免机器拼字常见的「语义不搭」。全过程在服务器本地完成，不调用任何外部接口。'],
        ['同一个出生信息，每次结果都一样吗？', '一样。排盘与打分都是确定性计算，同一组输入会得到同一组结果。候选字在满足条件时会有随机挑选，但打分与排序规则固定。'],
        ['免费能看多少？', '免注册即可看到 4 组完整方案，包含名字、拼音、五行、总分与简评。解锁后可查看全部候选方案以及八维打分明细、康熙笔画、诗词出处等完整依据。'],
        ['八字排盘的口径是什么？', '年柱以立春换年，月柱按太阳黄经每 30° 换月，日柱由儒略日推算（子时换日默认 23:00），时柱按五鼠遁推算。这是常见的四柱排盘口径之一，不同流派在换日时点上可能略有差异。'],
        ['结果能当作命理结论吗？', '不能。本站结果属民俗文化参考，五行喜用为简化模型估算，不构成命理结论、人生预测或任何决策依据。'],
        ['你们的数据是从哪来的？', '字库的字音取自 Unicode Unihan 数据库，简体笔画取自 cnchar 开源字库，两个源都拿原字库逐字比对过，谁在哪个字段上更准是有数据支撑的；诗词出处逐句校对后录入，英文名与宠物名来自公开词表。完整的来源、校验情况与授权说明见「关于本站 · 方法与数据」。'],
        ['怎么判断结果靠不靠谱？', '分两类看。文化分（音韵·字义·搭配·独特·字形）是可自行判断的——念着顺不顺、字义正不正向、字形匀不匀称，你自己就能验证；命理分（五行·五格·生肖）属传统民俗框架，不是科学结论。本站把两类分数分开列，不混成一个数字，所有口径与权重都在「关于本站」页公开，可对照复核。'],
    ] as $i => $f): ?>
      <details class="faq-item"<?= $i === 0 ? ' open' : '' ?>>
        <summary><?= e($f[0]) ?></summary>
        <div class="faq-body"><p><?= e($f[1]) ?></p></div>
      </details>
    <?php endforeach; ?>
  </div>
</section>

<section class="section" id="quanzhan-suoyin">
  <div class="section-head">
    <span class="sec-num">拾</span></span>
    <h2>全站索引</h2>
    <span class="muted" style="font-size:12px">按层级铺开，可直接进入任一层</span>
  </div>

  <div class="card">
    <div class="card-head"><h3>姓氏索引</h3><span class="muted" style="font-size:12px"><?= count($indexSurnames) ?> 个姓氏</span></div>
    <div class="chips">
      <?php foreach ($indexSurnames as $s): ?>
        <a class="tag" href="<?= e(url('xingshi/' . rawurlencode($s['surname']) . '/')) ?>"><?= e($s['surname']) ?><span class="muted"><?= e($s['pinyin']) ?></span></a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3>分面索引</h3><span class="muted" style="font-size:12px">按维度直接进入分面页</span></div>
    <?php foreach ($indexFacets as $group => $items): ?>
      <p class="muted" style="margin:10px 0 4px;font-size:13px"><?= e($group) ?></p>
      <div class="chips">
        <?php foreach ($items as $it): ?>
          <a class="tag" href="<?= e(url($it['url'])) ?>"><?= e($it['label']) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="card-head"><h3>汉字索引</h3><span class="muted" style="font-size:12px">高频 <?= count($indexChars) ?> 字 · <a href="<?= e(url('zidian/juhe/')) ?>">全部 <?= (int) $stats['chars'] ?> 字 →</a></span></div>
    <div class="chips">
      <?php foreach ($indexChars as $c): ?>
        <a class="tag" href="<?= e(url('zi/' . rawurlencode($c['char']) . '/')) ?>"><?= e($c['char']) ?><span class="muted"><?= e($c['wuxing']) ?></span></a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3>高分名字索引</h3><span class="muted" style="font-size:12px">按综合评分排序</span></div>
    <div class="chips">
      <?php foreach ($indexNames as $n): ?>
        <a class="tag" href="<?= e(url('mingzi/' . (int) $n['id'] . '/')) ?>"><?= e($n['name']) ?><span class="muted"><?= (int) $n['score'] ?></span></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
