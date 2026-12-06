<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>
<div class="grid grid-2" style="align-items:start">
  <div class="card">
    <h1 style="font-size:22px"><?= e($meta['h1']) ?></h1>
    <p class="muted"><?= e($meta['desc']) ?></p>
    <form id="qiming-form" action="<?= e(url('api/qiming')) ?>" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="scene" value="<?= e($scene) ?>">

      <div class="form-row">
        <label>姓氏</label>
        <input type="text" name="surname" maxlength="4" placeholder="如：李" required>
        <div class="form-hint">支持单姓与复姓，仅限汉字</div>
      </div>

      <?php if ($meta['need_name']): ?>
        <div class="form-row">
          <label>名字</label>
          <input type="text" name="given_name" maxlength="4" placeholder="如：子涵" required>
          <div class="form-hint">1–2 个汉字，将按八维模型打分</div>
        </div>
      <?php else: ?>
        <div class="form-row">
          <label>名字字数</label>
          <div class="radio-group">
            <label><input type="radio" name="name_length" value="2" checked>双字名</label>
            <label><input type="radio" name="name_length" value="1">单字名</label>
          </div>
        </div>
        <div class="form-row">
          <label>辈分字（可选）</label>
          <input type="text" name="fixed_chars" maxlength="1" placeholder="如：德">
          <div class="form-hint">填写后该字会固定为名字的第一个字，另一个字由系统筛选（只取 1 个字）</div>
        </div>
      <?php endif; ?>

      <div class="form-row">
        <label>性别</label>
        <div class="radio-group">
          <label><input type="radio" name="sex" value="1" checked>男</label>
          <label><input type="radio" name="sex" value="0">女</label>
        </div>
      </div>

      <div class="form-row">
        <label>出生日期（公历）</label>
        <?php $bd_prefix = 'qf-'; include __DIR__ . '/../partials/birth_date.php'; unset($bd_prefix); ?>
        <div class="form-hint">年柱以立春为界，未过立春按上一年计</div>
      </div>

      <div class="form-row">
        <label>出生时辰</label>
        <select name="birth_hour" required>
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
        <div class="form-hint">若只知大概时间，选最接近的时段即可</div>
      </div>

      <div class="form-row">
        <label>出生地（可选）</label>
        <input type="text" name="birth_place" maxlength="32" placeholder="如：浙江杭州">
        <div class="form-hint">仅作记录，不参与计算</div>
      </div>

      <div class="form-row">
        <label>出生地经度（可选）</label>
        <input type="number" name="birth_lon" step="0.01" min="73" max="135" placeholder="如：116.40">
        <div class="form-hint">填写后按真太阳时校正时柱：经度每偏离东经 120° 一度相差 4 分钟，再叠加均时差。不填则按北京时间排盘。</div>
      </div>

      <div class="form-row">
        <label>用字偏好</label>
        <div class="radio-group">
          <label><input type="checkbox" name="avoid_trendy" value="1"> 避开网红高频字</label>
        </div>
        <div class="form-hint">排除近年撞名率偏高的用字（如梓、涵、萱、诺一类）</div>
      </div>

      <button type="submit" class="btn btn-block">开始起名</button>
      <p id="form-tip" class="form-hint" style="color:#a4342a"></p>
      <p class="form-hint">免费查看 4 组完整方案；解锁全部方案 ¥<?= e(number_format((float) $price, 2)) ?>。</p>
    </form>
  </div>

  <div>
    <div class="card">
      <h3>这套系统怎么算</h3>
      <ol class="muted" style="padding-left:18px;margin:0">
        <li>按公历生日与时辰排出年、月、日、时四柱，年柱以立春换年，月柱按太阳黄经每 30° 换月。</li>
        <li>统计八字五行分布，按十神同类/异类配比与月令加权估算日主强弱，得出喜用与忌神。</li>
        <li>从本地字库筛选性别适配、未被排除的候选字，优先取喜用五行的字。</li>
        <li>组合后逐名计算音韵、字义、搭配、独特、五行、五格、生肖、字形八维得分，按总分排序。</li>
      </ol>
    </div>
    <div class="card">
      <h3>常用起名字</h3>
      <div class="chips">
        <?php foreach ($hotChars as $c): ?>
          <a class="char-chip" href="<?= e(url('zi/' . rawurlencode($c['char']) . '/')) ?>">
            <b><?= e($c['char']) ?></b><span><?= e($c['wuxing']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card">
      <p class="muted" style="margin:0">
        起名结果由本地规则库计算得出，属民俗文化参考，不构成命理结论或人生预测。
        所有数据均可复现，不调用任何外部服务。
      </p>
    </div>
  </div>
</div>
