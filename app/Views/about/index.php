<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>

<section class="section">
  <div class="section-head">
    <h1>关于本站：方法、数据来源与能力边界</h1>
    <p class="muted">本页逐项说明本站怎么算、数据从哪来、哪些能核验、哪些做不到。不需要相信我们，对照着看就行。</p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">壹</span>
    <h2>本站做什么</h2>
  </div>
  <div class="card">
    <p>本站是一个<b>本地字库 + 规则算法</b>的起名工具：先在服务器上完成四柱排盘与五行喜用估算，再从字库中按笔画、音韵、语义条件筛字，最后用八维模型打分排序。</p>
    <p>有三件事你可以直接验证，不需要相信我们：</p>
    <ul>
      <li><b>结果可复现</b>：排盘与打分都是确定性计算，同一组输入永远得到同一组结果；候选字在满足条件时会有随机挑选，但打分与排序规则固定。</li>
      <li><b>不调用外部服务</b>：全过程在服务器本地完成，不请求任何第三方接口，出生信息不会外传。</li>
      <li><b>口径公开</b>：算法规则、数据来源、评分权重都在本页逐项列出，可对照复核。</li>
    </ul>
    <p class="muted">当前站内数据：字库 <b><?= (int) $stats['chars'] ?></b> 字、姓氏笔画表 <b><?= (int) $stats['surnames'] ?></b> 条、诗词出处 <b><?= (int) $stats['poems'] ?></b> 条、名字详情页 <b><?= number_format((int) $stats['names']) ?></b> 个、知识文章 <b><?= (int) $stats['articles'] ?></b> 篇。这些数字由页面实时统计，不是宣传口径。</p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">贰</span>
    <h2>数据从哪来</h2>
  </div>
  <div class="card">
    <p>字库的<b>字形与读音走公开数据源</b>，人工只负责选择收录哪些字、以及撰写寓意释义。每个字段的来源与校验情况如下：</p>
    <table>
      <thead><tr><th style="width:110px">字段</th><th style="width:240px">来源</th><th>校验情况</th></tr></thead>
      <tbody>
        <tr><td>拼音</td><td><a href="https://www.unicode.org/charts/unihan.html" rel="nofollow noopener" target="_blank">Unicode Unihan</a> 数据库 <code>kMandarin</code> 字段</td><td>与原字库 298 字逐字比对，297 项一致</td></tr>
        <tr><td>简体笔画</td><td>cnchar 开源字库（中文作者维护）</td><td>同样 298 字比对，297 项一致</td></tr>
        <tr><td>康熙笔画</td><td>康熙字典归部规则推算</td><td>等于简体笔画加部首修正（艹 +3、氵 +1、钅 +3），可逐字验算</td></tr>
        <tr><td>姓氏笔画</td><td>姓氏康熙笔画表</td><td>简繁同形者同口径，简繁异形者取繁体字形</td></tr>
        <tr><td>诗词出处</td><td>逐句校对后录入</td><td>每条标注出处与作者，不收录无法核实的条目</td></tr>
        <tr><td>英文名</td><td>公开英文名列表，PDDL 1.0 / CC0 1.0 授权</td><td>只含拼写与性别归属，<b>不含语源释义</b></td></tr>
        <tr><td>宠物名</td><td>公开词表整理</td><td>只做归并与分类，未新增杜撰的名字</td></tr>
      </tbody>
    </table>
    <p class="muted">关于笔画口径：Unihan 的 <code>kTotalStrokes</code> 按康熙字形计，含艹 / 阝 / 衤部件的字会比简体口径多算 1 笔，与简体口径对不上；cnchar 与简体口径一致，所以简体笔画取 cnchar。而多音字上 cnchar 取首读（如「茜」读 xī），Unihan 给出的读音与原字库的人工选择一致（qiàn），所以拼音取 Unihan。两个源各自用在更准的字段上，是有比对数据支撑的，不是随手挑的。</p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">叁</span>
    <h2>名字是怎么算出来的</h2>
  </div>
  <div class="card">
    <table>
      <thead><tr><th style="width:130px">环节</th><th>口径</th></tr></thead>
      <tbody>
        <tr><td>年柱</td><td><b>以立春换年</b>，不是正月初一；立春时刻按太阳视黄经达 315° 的瞬时计算</td></tr>
        <tr><td>月柱</td><td>以太阳视黄经每 30° 换月，立春起为寅月</td></tr>
        <tr><td>日柱</td><td>儒略日数推算，子时换日（默认 23:00 起算新一日）</td></tr>
        <tr><td>时柱</td><td>五鼠遁（由日干推时干）</td></tr>
        <tr><td>节气</td><td>Meeus 太阳视黄经公式 + 迭代求解，不依赖任何外部历法库</td></tr>
        <tr><td>真太阳时</td><td>（出生地经度 − 120）× 4 分钟 + 均时差；填写出生地后自动校正时柱</td></tr>
        <tr><td>康熙笔画</td><td>简体笔画 + 部首修正（艹 +3、氵 +1、钅 +3），逐字可验</td></tr>
        <tr><td>五格数理</td><td>按单姓 / 复姓 × 单名 / 双名四种公式计算；超过 81 者减 80 归一</td></tr>
        <tr><td>三才配置</td><td>取天格、人格、地格的五行关系，按显式生克判定，不套用现成吉凶表</td></tr>
      </tbody>
    </table>
    <h3>八维评分权重</h3>
    <table>
      <thead><tr><th style="width:100px">维度</th><th style="width:56px">权重</th><th style="width:66px">基准分</th><th>说明</th></tr></thead>
      <tbody>
        <tr><td>搭配</td><td>24%</td><td>55</td><td>两字语义域是否相承、气质是否一致、性别倾向是否冲突</td></tr>
        <tr><td>五行</td><td>20%</td><td>60</td><td>是否补喜用、忌神惩罚、两字之间相生还是相克</td></tr>
        <tr><td>音韵</td><td>16%</td><td>55</td><td>声调起伏、声母韵母重复、与姓氏是否同音、谐音禁忌</td></tr>
        <tr><td>字义</td><td>14%</td><td>50</td><td>意象质量、能否溯源到诗词出处、褒贬与生僻</td></tr>
        <tr><td>字形</td><td>10%</td><td>65</td><td>笔画是否均衡、结构是否错落、部首是否重复</td></tr>
        <tr><td>独特</td><td>6%</td><td>动态</td><td>用字热度在站内分布中的百分位，两端收敛</td></tr>
        <tr><td>五格</td><td>6%</td><td>60</td><td>人格 / 地格 / 总格吉凶、三才配置</td></tr>
        <tr><td>生肖</td><td>4%</td><td>65</td><td>生肖宜忌字根优先，无字根命中时回落到五行</td></tr>
      </tbody>
    </table>
    <p class="muted">权重是业务配置，集中定义在一处，可整体替换；数据不足的维度会自动跳过并按剩余权重归一，不会用 0 分拉低总分。</p>
    <p><b>基准分</b>是该维度「未扣分、未加分时的起点」，不是满分。所以一项显示 50 分，可能只是起点低、并没有被扣分；反之 80 分也可能是从低起点靠加分项走上来的。结果页对低于 70 分的维度会直接列出扣分项与扣分数，没有扣分项时会标出基准分。</p>
    <p class="muted"></p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">肆</span>
    <h2>哪些能自己判断，哪些只是参考</h2>
  </div>
  <div class="card">
    <p>这是本站与多数起名站点最直接的区别：<b>两套可信度不同的体系，分开呈现，不混成一个数字。</b></p>
    <table>
      <thead><tr><th style="width:150px">类别</th><th style="width:170px">包含维度</th><th>可信度</th></tr></thead>
      <tbody>
        <tr><td><b>文化分</b></td><td>音韵 · 字义 · 搭配 · 独特 · 字形</td><td>读音顺不顺、字义正不正向、字形匀不匀称——<b>你可以自己判断，不必采信我们</b></td></tr>
        <tr><td><b>命理分</b></td><td>五行 · 五格 · 生肖</td><td>传统民俗分析框架，<b>不是可实验验证的科学结论</b>，仅供参考</td></tr>
      </tbody>
    </table>
    <p class="muted">在结果页上，这两类分数是分别列出的。如果报告说「音律良好」而你自己念着别扭，请相信自己的嘴。</p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">伍</span>
    <h2>我们做不到什么</h2>
  </div>
  <div class="card">
    <p>把边界写清楚，比多列几条优点更有用。以下都是本站<b>不提供</b>的能力：</p>
    <ul>
      <li><b>不预测人生。</b>任何结果都不构成命理结论、人生预测或决策依据。</li>
      <li><b>五行喜用是简化模型。</b>按十神配比与月令加权估算日主强弱，与专业命理师的手工推演不等价。</li>
      <li><b>数理口径不代表唯一正确。</b>81 数理吉凶表与康熙笔画在不同出版物之间存在版本差异；本站把口径写死在代码与数据表中，保证站内自洽，但不宣称这是唯一标准。</li>
      <li><b>重名率不是户籍数据。</b>站内按字库用字热度计算百分位，只反映本站收录范围，用于同一批候选之间的相对比较，不是全国人口统计口径。</li>
      <li><b>英文名没有语源释义。</b>数据源只含拼写与性别，没有可靠来源的释义我们不写。</li>
      <li><b>商标不构成注册可行性判断。</b>页面只做显著性提示，不提供近似检索，最终以商标局审查为准。</li>
      <li><b>生肖字根属民间约定。</b>不同流派的宜忌表并不一致，本站采用其中一套通行的。</li>
    </ul>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">陆</span>
    <h2>你可以怎么核验</h2>
  </div>
  <div class="card">
    <ul>
      <li><b>排盘</b>：站内固化了若干已知时间点的四柱回归用例，例如 2024-05-20 10:00 → 甲辰 己巳 甲申 己巳、2000-01-01 12:00 → 己卯 丙子 戊午 戊午。可拿任何一本万年历对照。</li>
      <li><b>笔画</b>：字库每个字都同时标注简体与康熙两套笔画，康熙口径的差值来源（部首修正）是固定的，可逐字验算。</li>
      <li><b>字音</b>：拼音来自 Unihan，可直接到 Unicode 官网查对应字。</li>
      <li><b>评分</b>：权重表在本页列出，用字依据在结果页逐项展开。</li>
      <li><b>复现</b>：同一组出生信息重复提交，结果一致。</li>
    </ul>
    <p class="muted">发现任何一项对不上，都欢迎指出——可复核是本页所有说法的前提。</p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">柒</span>
    <h2>为什么字库只收 <?= (int) $stats['chars'] ?> 字</h2>
  </div>
  <div class="card">
    <p>汉字总量很大，但真正用于起名的字高度集中。历代字书的收字量是这样的：《康熙字典》收 47035 字，GB2312 收录 6763 字（一级常用字 3755 个），GBK 扩展到 21886 字，GB18030 收录汉字 70244 个。而日常用字的集中度极高——数百个高频字就覆盖了绝大部分使用量。</p>
    <p>起名用字更是其中很小的一部分。本站字库只收<b>简繁同形的常用取名用字</b>，宁可少收也不收笔画口径存疑的字：笔画要喂进五格与三才计算，一个字的口径不确定，整组结论就不可信。所以字库规模不大，但每个字的字形、读音、笔画都能追溯来源。</p>
    <p class="muted">关于生僻字：字库外的字不代表不能用，但生僻字在户籍、银行、机票等系统里另有实际麻烦，详见<a href="<?= e(url('zhishi/shengpizi/')) ?>">生僻字取名有哪些实际麻烦</a>。</p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">捌</span>
    <h2>本站刻意不做的事</h2>
  </div>
  <div class="card">
    <p>起名这一行的信任成本很高：虚构的头衔、一秒生成的「99 分报告」、低价引流后的二次加价，都是常见套路。
       下面几条是本站主动放弃的做法，也可以当成你判断任何一个起名网站是否值得参考的清单。</p>
    <ul>
      <li><b>不编造头衔与传承。</b>本站没有「第几代传人」「协会会长」「十大专家榜单」这类身份。页面上的每个结论都指向具体的算法或数据表，而不是某个人的资历。</li>
      <li><b>不展示无法核实的数字。</b>不写「服务 N 万人次」「满意度 97%」「行业排名第一」——这类数字没有第三方可查的来源，写了也只是营销。</li>
      <li><b>不制造焦虑。</b>不使用「名字起不好影响一生」「改名改运」这类说法。名字的分量在读音、字义与文化出处，不在许诺命运。</li>
      <li><b>不把分数当结论。</b>八维评分是站内口径的相对值，用于同一批候选之间的比较，不是绝对好坏，也不能跨站比较。</li>
      <li><b>不收手机号、不强制注册。</b>排盘与打分不需要手机号，站内也不做短信营销；需要看完整方案时才涉及下单。</li>
      <li><b>不做低价引流后加价。</b>价格在下单前一次性展示，没有「升级解锁」「加钱精修」的二次收费。</li>
      <li><b>不伪造案例与评价。</b>本站没有用户评价墙——没有真实可追溯的评价，就不摆出来。</li>
    </ul>
    <p class="muted">如果别的站承诺「不满意全额退」「100% 满意为止」，建议对照它的收费方式与退款条款再看一遍。
       本站不做这类承诺，只把付费前能看到的内容说清楚。</p>
  </div>
</section>

<section class="section">
  <div class="section-head">
    <span class="sec-num">玖</span>
    <h2>免费能用到什么程度</h2>
  </div>
  <div class="card">
    <p>站内的排盘、打分、汉字大全、姓氏、生肖、诗词、重名查询与知识文章<b>全部免费</b>，不需要注册，不需要手机号，也没有次数限制。</p>
    <p>起名工具免费给<b>4 组完整方案</b>，含四柱排盘与五行分布。要看完全部候选、排序依据与八维打分明细时才需要下单：<b>单次 ¥<?= e(app('price')) ?></b>，不是订阅，不自动续费。</p>
    <ul>
      <li>不弹窗，不强制关注，不要求留手机号。</li>
      <li>不用付费功能，其他工具照常可用。</li>
      <li>价格在下单前一次性展示，没有「升级解锁」「加钱精修」这类二次收费。</li>
    </ul>
    <p>把这一节写在前面，是因为免费额度与付费边界如果藏在流程末尾，用户往往要填完出生信息才知道要花钱。我们把它提前说清楚。</p>
  </div>
</section>

<?php include __DIR__ . '/../partials/faq.php'; ?>
