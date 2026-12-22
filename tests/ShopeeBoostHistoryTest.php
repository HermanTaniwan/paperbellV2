<?php
declare(strict_types=1);
require __DIR__.'/../src/ShopeeBoostHistory.php';
require __DIR__.'/../src/ShopeeBoostService.php';
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$path = tempnam(sys_get_temp_dir(), 'paperbell-boost-');
try {
    $store = new ShopeeBoostHistory($path);
    $now = new DateTimeImmutable('2026-12-22T12:00:00+07:00');
    $product = static fn(int $id): array => ['item_id'=>$id, 'name'=>'Planner '.$id, 'sku'=>'SKU-'.$id];
    $runs = [
        ['at'=>'2026-11-22T11:59:59+07:00', 'status'=>'boosted', 'selected'=>[$product(1)]],
        ['at'=>'2026-11-22T05:00:00Z', 'status'=>'boosted', 'selected'=>$product(2)],
        ['at'=>'2026-12-01T12:00:00+07:00', 'status'=>'preview', 'selected'=>[$product(3)]],
        ['at'=>'2026-12-02T12:00:00+07:00', 'status'=>'failed', 'selected'=>[$product(4),$product(5)], 'boosted_item_ids'=>['4']],
        ['at'=>'2026-12-03T12:00:00+07:00', 'status'=>'error', 'reason'=>'Connection failed'],
        ['at'=>'2026-12-04T12:00:00+07:00', 'status'=>'skipped'],
    ];
    file_put_contents($path, implode(PHP_EOL, array_map('json_encode', $runs)).PHP_EOL);
    $view = $store->overview($now);
    check(array_column($view['items'], 'item_id') === ['4','2'], 'Show confirmed partial and legacy successes, newest first.');
    check($view['items'][0]['name'] === 'Planner 4' && $view['items'][0]['sku'] === 'SKU-4', 'Product details missing.');
    check(count(file($path)) === 5 && !str_contains(file_get_contents($path), '11:59:59'), 'Expired history must be removed from disk.');
    $selectionHistory = ShopeeBoostService::history($store->runs(null, $now), '2026-12-22');
    check(!isset($selectionHistory['boosted'][1]) && isset($selectionHistory['boosted'][2],$selectionHistory['boosted'][4]), 'Selection must use retained confirmed history.');
    $store->runs(['at'=>$now->format(DATE_ATOM),'status'=>'boosted','selected'=>[$product(6)]], $now);
    check(array_column($store->overview($now)['items'], 'item_id') === ['6','4','2'], 'Append must preserve retained records.');
    check(ShopeeBoostHistory::cutoff(new DateTimeImmutable('2026-03-31T12:34:56+07:00'))->format(DATE_ATOM) === '2026-02-28T12:34:56+07:00', 'Month-end cutoff must clamp to February.');
    check(ShopeeBoostHistory::cutoff(new DateTimeImmutable('2028-03-31T12:34:56+07:00'))->format('Y-m-d') === '2028-02-29', 'Leap year cutoff failed.');
    $corrupt = json_encode($runs[0]).PHP_EOL.'broken JSON'.PHP_EOL;
    file_put_contents($path, $corrupt);
    try { $store->overview($now); throw new RuntimeException('Malformed history was accepted.'); }
    catch (JsonException $e) { check(file_get_contents($path) === $corrupt, 'Malformed history must remain intact for inspection.'); }
    file_put_contents($path, '');
    check($store->overview($now)['items'] === [], 'Empty history should be supported.');
    echo "Shopee boost history tests passed\n";
} finally { unlink($path); }
