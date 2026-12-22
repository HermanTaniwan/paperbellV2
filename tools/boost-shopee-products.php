<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$root = dirname(__DIR__);
foreach (['Database', 'OAuthVault', 'MarketplaceOAuthService', 'ShopeeBoostService'] as $class) require_once $root.'/src/'.$class.'.php';
date_default_timezone_set('Asia/Jakarta');
$dir = $root.'/storage/shopee-boost';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException('Cannot create boost directory.');
$lock = fopen($dir.'/worker.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { fwrite(STDERR, "Boost already running.\n"); exit(1); }
$send = in_array('--send', $argv, true);
$log = static function(array $result) use ($dir): void {
    $line = json_encode(['at'=>date(DATE_ATOM)] + $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
    if (file_put_contents($dir.'/runs.jsonl', $line, FILE_APPEND | LOCK_EX) === false) throw new RuntimeException('Cannot write boost log.');
    echo $line;
};
try {
    $runs = [];
    if (is_file($dir.'/runs.jsonl')) {
        $file = new SplFileObject($dir.'/runs.jsonl', 'r');
        foreach ($file as $line) {
            if (trim((string)$line) === '') continue;
            $runs[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        }
    }
    $history = ShopeeBoostService::history($runs, date('Y-m-d'));
    $config = require $root.'/config.php';
    $oauth = new MarketplaceOAuthService(Database::mysql($config['mysql']), new OAuthVault($config['oauth']['key_file']), $config['oauth']);
    $request = static function(string $method, string $path, array $extra, ?array $body) use ($oauth): array {
        $auth = $oauth->credentials('shopee');
        $cfg = $auth['config']; $partner = (string)$cfg['partner_id']; $token = (string)$auth['access_token']; $shop = (string)$auth['account_id']; $ts = time();
        $query = ['partner_id'=>$partner, 'timestamp'=>$ts, 'access_token'=>$token, 'shop_id'=>$shop, 'sign'=>hash_hmac('sha256', $partner.$path.$ts.$token.$shop, (string)$cfg['partner_key'])] + $extra;
        $ch = curl_init(rtrim((string)($cfg['api_host'] ?? 'https://partner.shopeemobile.com'), '/').$path.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>15, CURLOPT_TIMEOUT=>45, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CUSTOMREQUEST=>$method]);
        if ($body !== null) curl_setopt_array($ch, [CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_POSTFIELDS=>json_encode($body, JSON_THROW_ON_ERROR)]);
        $raw = curl_exec($ch); $http = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        if ($raw === false || $http !== 200) throw new RuntimeException('Shopee transport failed (HTTP '.$http.').');
        $json = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($json) || !in_array((string)($json['error'] ?? ''), ['', '0'], true)) {
            // Only expose the API error code, never signed URLs or tokens.
            $code = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)($json['error'] ?? 'invalid_response'));
            throw new RuntimeException('Shopee API error: '.substr($code, 0, 100));
        }
        return $json;
    };
    $result = (new ShopeeBoostService($request))->run($send, $history);
    $log($result);
    exit($result['status'] === 'failed' ? 1 : 0);
} catch (Throwable $e) {
    $log(['status'=>'error', 'type'=>get_class($e), 'reason'=>$e instanceof RuntimeException && str_starts_with($e->getMessage(), 'Shopee ') ? $e->getMessage() : 'Job failed; inspect connection/configuration.']);
    exit(1);
}
