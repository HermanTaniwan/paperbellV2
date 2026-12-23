<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=dirname(__DIR__);
foreach(['Database','OAuthVault','MarketplaceOAuthService','ShopeeMonitoringClient','ShopeeDailyMonitoring'] as $class)require_once $root.'/src/'.$class.'.php';
date_default_timezone_set('Asia/Jakarta');
$options=getopt('',['dry-run','publish','preview:']);$dry=isset($options['dry-run']);
$dir=$root.'/storage/shopee-daily-monitoring';
if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Cannot create monitoring directory.');
$lock=fopen($dir.'/worker.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){fwrite(STDERR,"Monitoring already running.\n");exit(1);}
$log=static function(array $result)use($dir,$dry){$row=['observed_at_wib'=>date(DATE_ATOM),'dry_run'=>$dry]+$result;$line=json_encode($row,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;if(!$dry)file_put_contents($dir.'/runs.jsonl',$line,FILE_APPEND|LOCK_EX);echo $line;};
$atomic=static function(string $path,string $content):void{$tmp=$path.'.'.bin2hex(random_bytes(5)).'.tmp';if(file_put_contents($tmp,$content,LOCK_EX)===false)throw new RuntimeException('csv_write_failed');if(!rename($tmp,$path)){@unlink($tmp);throw new RuntimeException('csv_replace_failed');}};
try{
    $config=require $root.'/config.php';$db=Database::mysql($config['mysql']);
    $oauth=new MarketplaceOAuthService($db,new OAuthVault($config['oauth']['key_file']),$config['oauth']);
    $client=new ShopeeMonitoringClient($oauth);$collector=new ShopeeDailyMonitoring(Closure::fromCallable([$client,'get']));
    $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'));$rows=[];$items=[];$failures=[];
    try{$snapshot=$collector->products($now);$rows[]=$snapshot['row'];$items=$snapshot['items'];}catch(Throwable $e){$failures[]='product_snapshot_failed';$r=ShopeeDailyMonitoring::emptyRow($now->format('Y-m-d'),$now->format(DATE_ATOM),'shopee_openapi_item_extra_snapshot');$r['status']='error';$r['freshness']='unavailable';$r['note']='Read failed; no values fabricated. See runs.jsonl.';$rows[]=$r;}
    // Revisit the last three CREATED-date cohorts for late payments/cancellations.
    for($i=1;$i<=3;$i++){
        $date=$now->setTime(0,0)->modify('-'.$i.' days');
        try{$rows[]=$collector->orders($date,$now);}catch(Throwable $e){$failures[]='orders_read_failed_'.$date->format('Y-m-d');$r=ShopeeDailyMonitoring::emptyRow($date->format('Y-m-d'),$now->format(DATE_ATOM),'shopee_openapi_orders_created_cohort');$r['status']='error';$r['freshness']='unavailable';$r['note']='Read failed; no values fabricated. See runs.jsonl.';$rows[]=$r;}
    }
    foreach($rows as $row)if($row['status']==='partial')$failures[]='partial_'.$row['source'];
    if(!$dry){
        $db->exec('CREATE TABLE IF NOT EXISTS shopee_daily_monitoring (data_date DATE NOT NULL,source VARCHAR(80) NOT NULL,payload LONGTEXT NOT NULL,PRIMARY KEY(data_date,source)) ENGINE=InnoDB');
        $db->exec('CREATE TABLE IF NOT EXISTS shopee_item_metric_snapshots (snapshot_date DATE NOT NULL,item_id VARCHAR(50) NOT NULL,views BIGINT NULL,sale BIGINT NULL,observed_at_wib VARCHAR(40) NOT NULL,PRIMARY KEY(snapshot_date,item_id)) ENGINE=InnoDB');
        $db->beginTransaction();
        try{
            $save=$db->prepare('INSERT INTO shopee_daily_monitoring(data_date,source,payload) VALUES(?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)');
            foreach($rows as $row){
                // Failed retries must not erase a previously successful observation.
                if(in_array($row['status'],['error','partial'],true)){$old=$db->prepare('SELECT payload FROM shopee_daily_monitoring WHERE data_date=? AND source=?');$old->execute([$row['data_date'],$row['source']]);$previous=json_decode((string)($old->fetchColumn()?:'null'),true);if($previous&&!in_array($previous['status'],['error','partial'],true))continue;}
                $save->execute([$row['data_date'],$row['source'],json_encode($row,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
            }
            $saveItem=$db->prepare('INSERT INTO shopee_item_metric_snapshots(snapshot_date,item_id,views,sale,observed_at_wib) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE views=VALUES(views),sale=VALUES(sale),observed_at_wib=VALUES(observed_at_wib)');
            foreach($items as $item)$saveItem->execute([$now->format('Y-m-d'),$item['item_id'],$item['views'],$item['sale'],$now->format(DATE_ATOM)]);
            $db->commit();
        }catch(Throwable $e){$db->rollBack();throw $e;}
        $rows=[];foreach($db->query('SELECT payload FROM shopee_daily_monitoring ORDER BY data_date,source') as $stored)$rows[]=json_decode($stored['payload'],true,512,JSON_THROW_ON_ERROR);
    }
    // Reuse the existing imported shop-level history; do not modify its tables.
    $historic=$db->query('SELECT d.*,m.order_status FROM shopee_shop_stats_daily d JOIN shopee_shop_stats_monthly m ON m.month_start=d.month_start ORDER BY d.stat_date')->fetchAll();$known=[];
    foreach($historic as $day){$known[$day['stat_date']]=true;$r=ShopeeDailyMonitoring::emptyRow($day['stat_date'],$now->format(DATE_ATOM),'seller_centre_daily_import');$r['order_basis']=$day['order_status'];$r['unique_visitors']=(int)$day['visitors'];$r['product_clicks']=(int)$day['clicks'];$r['orders']=(int)$day['orders_count'];$r['sales_idr']=(float)$day['sales'];$r['conversion_rate']=(float)$day['conversion_rate'];$r['source_updated_at_wib']=date(DATE_ATOM,(int)$day['imported_at']);$r['freshness']='historical_manual_import';$r['status']='historical';$r['note']='Shop unique visitors per day; conversion is source order basis / product clicks (fraction). No current live shop-analytics feed.';$rows[]=$r;}
    foreach($db->query('SELECT stat_date,clicks,imported_at FROM shopee_product_clicks_daily ORDER BY stat_date') as $day){if(isset($known[$day['stat_date']]))continue;$r=ShopeeDailyMonitoring::emptyRow($day['stat_date'],$now->format(DATE_ATOM),'seller_centre_clicks_import');$r['product_clicks']=(int)$day['clicks'];$r['source_updated_at_wib']=date(DATE_ATOM,(int)$day['imported_at']);$r['freshness']='historical_manual_import';$r['status']='historical';$r['note']='Existing daily product-click import only; unique visitors, paid sales and ad spend unavailable.';$rows[]=$r;}
    $csv=ShopeeDailyMonitoring::csv($rows);$published=false;
    if(isset($options['preview'])){$preview=(string)$options['preview'];if(str_replace('\\','/',dirname($preview))!==str_replace('\\','/',$dir))throw new RuntimeException('preview_path_must_use_private_monitoring_directory');$atomic($preview,$csv);}
    if(!$dry){
        $atomic($dir.'/daily.csv',$csv);
        if(isset($options['publish'])){
            $settings=json_decode((string)file_get_contents($dir.'/publish.json'),true,512,JSON_THROW_ON_ERROR);$path=(string)($settings['csv_path']??'');
            $normalized=str_replace('\\','/',$path);
            if($normalized!=='G:/My Drive/Paperbell/Data/Shopee/paperbell-daily-monitoring.csv')throw new RuntimeException('unexpected_publish_path');
            if(!is_file($path))throw new RuntimeException('drive_target_not_found');
            $f=fopen($path,'rb');$header=fgetcsv($f,escape:'');fclose($f);if($header!==ShopeeDailyMonitoring::COLUMNS)throw new RuntimeException('drive_header_changed');
            $atomic($path,$csv);$published=true;
        }
    }
    $summary=['status'=>$failures?'partial':'ok','rows'=>count($rows),'item_snapshot_count'=>count($items),'latest_data_date'=>$now->modify('-1 day')->format('Y-m-d'),'published_csv'=>$published,'failures'=>$failures,'metric_limits'=>['live_unique_visitors'=>'unavailable_brand_portal_auth_missing','delta_pageviews'=>'withheld_window_not_verified','daily_ad_spend'=>'unavailable','google_sheets'=>'server_credentials_not_configured']];
    $log($summary);
    if($dry)echo json_encode(['live_preview'=>array_values(array_filter($rows,fn($r)=>str_starts_with($r['source'],'shopee_openapi')))],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
    exit($failures?1:0);
}catch(Throwable $e){$log(['status'=>'error','error_type'=>get_class($e),'reason'=>'Monitoring failed; credentials/raw orders were not logged.','published_csv'=>false]);exit(1);}
