<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$root = dirname(__DIR__);
foreach (['Database','OAuthVault','MarketplaceOAuthService','PaperbellSmtpMailer','OrderReturnNotifications','TikTokReturnReader'] as $class) require_once $root.'/src/'.$class.'.php';
date_default_timezone_set('Asia/Jakarta');
$dir = $root.'/storage/order-returns';
if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new RuntimeException('Cannot create return state directory.');
$lock = fopen($dir.'/worker.lock','c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { fwrite(STDERR,"Another return check is running.\n"); exit(1); }
$statePath = $dir.'/state.json';
$save = static function(array $state) use ($statePath): void {
    if (file_put_contents($statePath.'.tmp',json_encode($state,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),LOCK_EX) === false || !rename($statePath.'.tmp',$statePath)) throw new RuntimeException('Cannot save return state.');
};
try {
    $state = is_file($statePath) ? json_decode((string)file_get_contents($statePath),true,512,JSON_THROW_ON_ERROR) : ['last_checked'=>0,'records'=>[],'pending'=>[],'sent'=>[]];
    $config = require $root.'/config.php';
    $vault = new OAuthVault($config['oauth']['key_file']);
    $options=getopt('', ['send','check-smtp']);$send=isset($options['send']);
    $loadSmtp=static function()use($root,$vault):array{
        $smtp=json_decode($vault->decrypt((string)file_get_contents($root.'/storage/shopee-free-samples/smtp.encrypted')),true,512,JSON_THROW_ON_ERROR);
        PaperbellSmtpMailer::validate($smtp);return $smtp;
    };
    if(isset($options['check-smtp'])){$loadSmtp();echo "SMTP configuration ready.\n";exit;}
    $sendPending = static function() use (&$state,$save,$loadSmtp): void {
        if (empty($state['pending'])) return;
        if (!empty($state['delivery'])) throw new RuntimeException('Previous delivery needs review.');
        $smtp = $loadSmtp();
        $id = bin2hex(random_bytes(16)); $ids = array_keys($state['pending']);
        $message = PaperbellSmtpMailer::message($smtp,'[Paperbell] Order retur / pengembalian dana',OrderReturnNotifications::emailText($state['pending']),$id);
        $state['delivery'] = ['message_id'=>$id,'notification_ids'=>$ids,'started_at'=>time(),'status'=>'sending']; $save($state);
        $result = PaperbellSmtpMailer::send($smtp,$message);
        if ($result['accepted']) {
            foreach ($ids as $key) { $state['sent'][$key] = ['at'=>time(),'message_id'=>$id]; unset($state['pending'][$key]); }
            unset($state['delivery']);
        } elseif ($result['uncertain']) { $state['delivery']['status'] = 'uncertain'; }
        else { unset($state['delivery']); }
        $state['last_mail_result'] = ['at'=>time()] + $result; $save($state);
        if (!$result['accepted']) throw new RuntimeException('SMTP did not confirm acceptance.');
    };
    // Collection continues even when a previous delivery needs manual review.
    $oauth = new MarketplaceOAuthService(Database::mysql($config['mysql']),$vault,$config['oauth']);
    $started=time();$scanned=0;$ok=true;$before=$state;
    try {
    $auth = $oauth->credentials('shopee'); $cfg = $auth['config'];
    $partner = (string)$cfg['partner_id']; $shop = (string)$auth['account_id']; $token = (string)$auth['access_token'];
    $started = time(); $since = $state['last_checked'] ? (int)$state['last_checked'] - 86400 : $started - 7*86400;
    // Bound each update-time window to seven days, including after downtime.
    for ($from = $since; $from <= $started; $from = $to + 1) {
        $to = min($started,$from + 7*86400 - 1); $complete = false;
        for ($page = 1; $page <= 200; $page++) {
            $path = '/api/v2/returns/get_return_list'; $ts = time();
            $q = ['partner_id'=>$partner,'timestamp'=>$ts,'access_token'=>$token,'shop_id'=>$shop,
                'sign'=>hash_hmac('sha256',$partner.$path.$ts.$token.$shop,(string)$cfg['partner_key']),
                'page_no'=>$page,'page_size'=>100,'update_time_from'=>$from,'update_time_to'=>$to];
            $ch = curl_init(rtrim($cfg['api_host'] ?? 'https://partner.shopeemobile.com','/').$path.'?'.http_build_query($q));
            curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>40]);
            $raw = curl_exec($ch); $http = (int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
            if ($raw === false || $http !== 200) throw new RuntimeException('Return request failed.');
            $json = json_decode($raw,true,512,JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR);
            if (!empty($json['error'])) { fwrite(STDERR,'Shopee return API error: '.preg_replace('/[^a-zA-Z0-9_.-]/','',(string)$json['error']).PHP_EOL); throw new RuntimeException('Return API rejected request.'); }
            $response = $json['response'] ?? [];
            if (!isset($response['return']) || !is_array($response['return']) || !array_key_exists('more',$response)) throw new RuntimeException('Invalid return response.');
            OrderReturnNotifications::collect($state,$response['return']); $scanned += count($response['return']);
            if (!$response['more']) { $complete = true; break; }
            usleep(150000);
        }
        if (!$complete) throw new RuntimeException('Return page limit reached.');
    }
    $state['last_checked'] = $started;
    $state['sources']['shopee']=['ok'=>true,'checkedAt'=>$started];
    } catch (Throwable $e) {
        $state=$before;$ok=false;$state['sources']['shopee']=['ok'=>false,'checkedAt'=>$started,'error'=>'Pemeriksaan retur Shopee gagal. Periksa koneksi marketplace.'];
    }
    $save($state);$before=$state;
    try {
    $auth = $oauth->credentials('tiktok');
    $since = empty($state['last_tiktok_checked']) ? $started - 7*86400 : (int)$state['last_tiktok_checked'] - 86400;
    for ($from=$since;$from<=$started;$from=$to+1) {
        $to=min($started,$from+7*86400-1);
        $rows=(new TikTokReturnReader())->read($auth,$from,$to);
        OrderReturnNotifications::collect($state,$rows,'tiktok'); $scanned+=count($rows);
    }
    $state['last_tiktok_checked']=$started;
    $state['sources']['tiktok']=['ok'=>true,'checkedAt'=>$started];
    } catch (Throwable $e) {
        $state=$before;$ok=false;$state['sources']['tiktok']=['ok'=>false,'checkedAt'=>$started,'error'=>$e->getCode()===105005?'Retur TikTok belum dapat diperiksa: aktifkan izin seller.return_refund.basic lalu otorisasi ulang koneksi TikTok Shop.':'Pemeriksaan retur TikTok gagal. Periksa koneksi marketplace.'];
    }
    $save($state);
    if ($send) {
        try { $sendPending(); } catch (Throwable $e) { $ok=false;fwrite(STDERR,'Return email requires review; see local delivery state.'.PHP_EOL); }
    }
    echo json_encode(['ok'=>$ok,'scanned'=>$scanned,'returns'=>count($state['records']),'pending'=>count($state['pending']),'sources'=>$state['sources'],'checkedAt'=>date(DATE_ATOM)]).PHP_EOL;
    exit($ok?0:1);
} catch (Throwable $e) {
    fwrite(STDERR,'Return check failed ('.get_class($e).'). Check local state and marketplace/SMTP configuration.'.PHP_EOL); exit(1);
}
