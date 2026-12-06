<?php
/**
 * 百度搜索资源平台「普通收录」主动推送。
 *
 * 新页面靠自然抓取往往要几天到几周，主动推送是把它直接送进抓取队列最快的办法。
 * 配额按站点下发（接口返回 remain），单次最多 1000 条 URL。
 *
 * 使用前提：
 *   1. 站点已在百度搜索资源平台完成验证；
 *   2. .env 配 QM_BAIDU_TOKEN（普通收录 → API 提交 里获取）；
 *   3. .env 配 QM_BASE_URL，且与平台上验证过的站点地址完全一致，
 *      否则接口会把 URL 判为 not_same_site 而不收录。
 */
final class BaiduPush
{
    /** 百度普通收录接口 */
    private const API = 'http://data.zz.baidu.com/urls';

    /** 单次提交上限（百度规定 1000 条/次） */
    private const BATCH = 1000;

    public static function token(): string
    {
        return trim((string) (getenv('QM_BAIDU_TOKEN') ?: ''));
    }

    /** 站点地址，以 / 结尾，且须与平台验证地址一致 */
    public static function site(): string
    {
        $base = rtrim((string) (app('base_url') ?: ''), '/');
        return $base === '' ? '' : $base . '/';
    }

    /** 前置条件检查 */
    public static function ready(): array
    {
        $token = self::token();
        $site = self::site();
        $items = [
            ['label' => '已配置推送 token', 'ok' => $token !== '', 'note' => $token !== '' ? '已配置（QM_BAIDU_TOKEN）' : '在 .env 配 QM_BAIDU_TOKEN'],
            ['label' => '站点地址已配置', 'ok' => $site !== '', 'note' => $site !== '' ? $site : '在 .env 配 QM_BASE_URL，需与百度平台验证过的站点一致'],
        ];
        $ok = true;
        foreach ($items as $it) {
            if (!$it['ok']) {
                $ok = false;
            }
        }
        return ['ok' => $ok, 'items' => $items, 'site' => $site];
    }

    /** 从 public/sitemap.xml 读出全部 URL */
    public static function urlsFromSitemap(): array
    {
        $file = dirname(__DIR__, 2) . '/public/sitemap.xml';
        if (!is_file($file)) {
            return [];
        }
        $xml = (string) @file_get_contents($file);
        if ($xml === '' || !preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#', $xml, $m)) {
            return [];
        }
        return array_values(array_unique($m[1]));
    }

    /**
     * 提交一批 URL（超过 1000 条只取前 1000 条）。
     * @return array{ok:bool,code:int,remain:?int,success:int,message:string}
     */
    public static function push(array $urls): array
    {
        $urls = array_values(array_unique(array_filter(array_map('trim', $urls))));
        if (!$urls) {
            return ['ok' => false, 'code' => 0, 'remain' => null, 'success' => 0, 'message' => '没有可推送的 URL'];
        }
        $ready = self::ready();
        if (!$ready['ok']) {
            $bad = [];
            foreach ($ready['items'] as $it) {
                if (!$it['ok']) {
                    $bad[] = $it['label'];
                }
            }
            return ['ok' => false, 'code' => 0, 'remain' => null, 'success' => 0, 'message' => '缺少条件：' . implode('、', $bad)];
        }
        $urls = array_slice($urls, 0, self::BATCH);
        $endpoint = self::API . '?site=' . rawurlencode($ready['site']) . '&token=' . rawurlencode(self::token());
        $raw = self::httpPost($endpoint, implode("\n", $urls));
        if ($raw === null) {
            return ['ok' => false, 'code' => 0, 'remain' => null, 'success' => 0, 'message' => '请求百度接口失败（网络不通或被拦截）'];
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return ['ok' => false, 'code' => 0, 'remain' => null, 'success' => 0, 'message' => '接口返回非 JSON：' . mb_substr($raw, 0, 200)];
        }
        if (isset($json['error'])) {
            return ['ok' => false, 'code' => 0, 'remain' => null, 'success' => 0, 'message' => '百度返回错误：' . (string) $json['error']];
        }
        $success = (int) ($json['success'] ?? 0);
        $bad = [];
        foreach (['not_same_site', 'not_valid'] as $k) {
            if (!empty($json[$k]) && is_array($json[$k])) {
                $bad[] = $k . ' ' . count($json[$k]) . ' 条';
            }
        }
        return [
            'ok' => $success > 0,
            'code' => 200,
            'remain' => isset($json['remain']) ? (int) $json['remain'] : null,
            'success' => $success,
            'message' => $success > 0
                ? '成功推送 ' . $success . ' 条' . ($bad ? '；未通过：' . implode('、', $bad) : '')
                : '没有 URL 被接受' . ($bad ? '（' . implode('、', $bad) . '）' : ''),
        ];
    }

    /**
     * 批量推送，按 1000 条分批；配额用尽即停。
     * @param callable|null $onBatch 每批回调 (已推条数, 本批结果)
     */
    public static function pushAll(array $urls, ?callable $onBatch = null): array
    {
        $urls = array_values(array_unique(array_filter($urls)));
        $total = count($urls);
        // 前置条件不满足时直接返回，否则会把「未提交」错显成「已提交 N 条」
        if (!self::ready()['ok']) {
            $probe = self::push($urls);
            return ['ok' => false, 'total' => $total, 'sent' => 0, 'success' => 0, 'batches' => 0, 'remain' => null, 'errors' => [$probe['message']]];
        }
        $sent = 0;
        $okCount = 0;
        $remain = null;
        $batches = 0;
        $errors = [];
        foreach (array_chunk($urls, self::BATCH) as $chunk) {
            $r = self::push($chunk);
            $batches++;
            $sent += count($chunk);
            $okCount += $r['success'];
            if ($r['remain'] !== null) {
                $remain = $r['remain'];
            }
            if (!$r['ok']) {
                $errors[] = $r['message'];
            }
            if ($onBatch) {
                $onBatch($sent, $r);
            }
            if ($remain !== null && $remain <= 0) {
                $errors[] = '配额已用尽，剩余 URL 未推送';
                break;
            }
        }
        return [
            'ok' => $okCount > 0,
            'total' => $total,
            'sent' => $sent,
            'success' => $okCount,
            'batches' => $batches,
            'remain' => $remain,
            'errors' => $errors,
        ];
    }

    private static function httpPost(string $url, string $body): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Content-Type: text/plain'],
                CURLOPT_TIMEOUT => 20,
                CURLOPT_CONNECTTIMEOUT => 8,
            ]);
            $out = curl_exec($ch);
            curl_close($ch);
            return is_string($out) && $out !== '' ? $out : null;
        }
        $ctx = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: text/plain\r\n",
            'content' => $body,
            'timeout' => 20,
            'ignore_errors' => true,
        ]]);
        $out = @file_get_contents($url, false, $ctx);
        return is_string($out) && $out !== '' ? $out : null;
    }
}
