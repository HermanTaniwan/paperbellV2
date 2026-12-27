<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/MarketplacePromotions.php';
require dirname(__DIR__).'/src/DashboardAnalyticsService.php';
function promoSame(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) throw new RuntimeException($message);
}
$dir = sys_get_temp_dir().'/paperbell-promos-'.bin2hex(random_bytes(6));
mkdir($dir);
$publish = $dir.'/publish.json';
$promoPath = $dir.'/marketplace-promotions.json';
$write = static function(array $days) use ($promoPath): void {
    file_put_contents($promoPath, json_encode(['schema_version'=>1,'timezone'=>'Asia/Jakarta','days'=>$days]));
};
try {
    promoSame([], MarketplacePromotions::load($publish), 'Missing config must be safe.');
    file_put_contents($publish, '{');
    promoSame([], MarketplacePromotions::load($publish), 'Malformed config must be safe.');
    file_put_contents($publish, json_encode(['csv_path'=>$dir.'/paperbell-daily-monitoring.csv']));
    promoSame([], MarketplacePromotions::load($publish), 'Missing Drive file must be safe.');
    file_put_contents($promoPath, '{');
    promoSame([], MarketplacePromotions::load($publish), 'Invalid JSON must be safe.');
    foreach ([['schema_version'=>2,'timezone'=>'Asia/Jakarta','days'=>[]],['schema_version'=>1,'timezone'=>'UTC','days'=>[]],['schema_version'=>1,'timezone'=>'Asia/Jakarta','days'=>'bad']] as $bad) {
        file_put_contents($promoPath,json_encode($bad));
        promoSame([],MarketplacePromotions::load($publish),'Invalid envelope must be safe.');
    }
    $special=['date'=>'2026-12-25','marketplace'=>'shopee','level'=>'special','title'=>'Gajian Sale','detail'=>'12.00 WIB; voucher terbatas','status'=>'observed','eligibility'=>'Belum terverifikasi'];
    $scheduled=array_replace($special,['date'=>'2026-12-31','status'=>'scheduled','detail'=>'20.00 WIB']);
    $write([$special,$special,$scheduled,array_replace($special,['date'=>'2026-12-26','level'=>'normal']),array_replace($special,['date'=>'2027-01-01','marketplace'=>'tiktok','level'=>'unknown']),array_replace($special,['date'=>'2026-02-30']),array_replace($special,['marketplace'=>'other']),array_replace($special,['status'=>'bad']),null]);
    $lookup=MarketplacePromotions::load($publish);
    promoSame(2,count($lookup['2026-12-25']['shopee']),'Preserve multiple promos per marketplace/date.');
    promoSame(false,isset($lookup['2026-12-25']['tiktok']),'Shopee must not flag TikTok.');
    promoSame('normal',$lookup['2026-12-26']['shopee'][0]['level'],'Keep regular days.');
    promoSame('scheduled',$lookup['2026-12-31']['shopee'][0]['status'],'Preserve schedule and time.');
    promoSame('20.00 WIB',$lookup['2026-12-31']['shopee'][0]['detail'],'Preserve schedule time.');
    promoSame('unknown',$lookup['2027-01-01']['tiktok'][0]['level'],'Keep explicit unknown distinct.');
    promoSame(4,count($lookup),'Ignore malformed records.');
    $from=new DateTimeImmutable('2026-12-25');$to=new DateTimeImmutable('2027-01-01');
    $current=DashboardAnalyticsService::summarize($from,$to,[],[],[]);
    $before=$current;
    foreach($current['items'] as &$day)$day['promotions']=$lookup[$day['date']]??new stdClass();
    unset($day);
    promoSame($before['summary'],$current['summary'],'Enrichment must preserve all financial/order totals.');
    promoSame(0,$current['items'][0]['total'],'Do not invent orders for a promo.');
    promoSame('special',$current['items'][0]['promotions']['shopee'][0]['level'],'Zero-order dates retain promo.');
    foreach($current['items'] as &$day)unset($day['promotions']);unset($day);
    promoSame($before,$current,'All existing fields must be unchanged.');
    $write([]);
    promoSame([],MarketplacePromotions::load($publish),'Re-read daily updates without a persistent cache.');
    file_put_contents($publish,json_encode(['csv_path'=>"bad\0path/file.csv"]));
    promoSame([],MarketplacePromotions::load($publish),'Invalid local paths must not break dashboard.');
    echo "MarketplacePromotionsTest passed\n";
} finally {
    foreach([$publish,$promoPath] as $path)if(is_file($path))unlink($path);
    rmdir($dir);
}
