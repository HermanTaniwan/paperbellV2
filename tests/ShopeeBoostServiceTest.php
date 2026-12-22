<?php
declare(strict_types=1);
require __DIR__.'/../src/ShopeeBoostService.php';
$writes = 0; $pages = [];
$request = static function($method, $path, $query, $body) use (&$writes, &$pages): array {
    if (str_ends_with($path, '/get_item_list')) {
        $pages[] = $query['offset'];
        return ['response'=>['item'=>[['item_id'=>$query['offset'] === 0 ? 1 : 2]], 'has_next_page'=>$query['offset'] === 0, 'next_offset'=>100]];
    }
    if (str_ends_with($path, '/get_item_base_info')) return ['response'=>['item_list'=>[
        ['item_id'=>1, 'item_status'=>'NORMAL', 'stock_info_v2'=>['summary_info'=>['total_available_stock'=>2]]],
        ['item_id'=>2, 'item_status'=>'NORMAL', 'stock_info_v2'=>['summary_info'=>['total_available_stock'=>0]]],
    ]]];
    $writes++;
    if ($body !== ['item_id_list'=>[1]]) throw new RuntimeException('Boosted unavailable product.');
    return ['response'=>['success_list'=>['item_id_list'=>[1]]]];
};
$service = new ShopeeBoostService($request);
if ($service->run()['status'] !== 'preview' || $writes !== 0 || $pages !== [0, 100]) throw new RuntimeException('Preview or pagination failed.');
if ($service->run(true)['status'] !== 'boosted' || $writes !== 1) throw new RuntimeException('Boost confirmation failed.');
$failure = new ShopeeBoostService(static function($method, $path, $query, $body) use ($request): array {
    return $method === 'POST' ? ['response'=>['failure_list'=>[['item_id'=>1, 'failed_reason'=>'cooldown']]]] : $request($method, $path, $query, $body);
});
if ($failure->run(true)['status'] !== 'failed') throw new RuntimeException('Unconfirmed boost reported as success.');
$batch = new ShopeeBoostService(static function($method, $path, $query, $body): array {
    if (str_ends_with($path, '/get_item_list')) return ['response'=>['item'=>array_map(fn($id)=>['item_id'=>$id], range(1, 7)), 'has_next_page'=>false]];
    if (str_ends_with($path, '/get_item_base_info')) return ['response'=>['item_list'=>array_map(fn($id)=>['item_id'=>$id, 'item_status'=>'NORMAL', 'stock_info_v2'=>['summary_info'=>['total_available_stock'=>5]]], range(1, 7))]];
    $ids = $body['item_id_list'];
    if (count($ids) !== 4 || count(array_unique($ids)) !== 4 || array_diff($ids, range(1,7))) throw new RuntimeException('Expected four distinct eligible products.');
    return ['response'=>['success_list'=>['item_id_list'=>$ids]]];
});
if ($batch->run(true)['status'] !== 'boosted') throw new RuntimeException('Batch boost failed.');
$partial = new ShopeeBoostService(static function($method, $path, $query, $body) use ($batch): array {
    if ($method === 'POST') return ['response'=>['success_list'=>['item_id_list'=>[$body['item_id_list'][0]]]]];
    if (str_ends_with($path, '/get_item_list')) return ['response'=>['item'=>[['item_id'=>1], ['item_id'=>2]], 'has_next_page'=>false]];
    return ['response'=>['item_list'=>array_map(fn($id)=>['item_id'=>$id, 'item_status'=>'NORMAL', 'stock_info_v2'=>['summary_info'=>['total_available_stock'=>5]]], [1,2])]];
});
if ($partial->run(true)['status'] !== 'failed') throw new RuntimeException('Partial success must not be reported as full success.');
$today = '2026-12-22';
$history = ShopeeBoostService::history([
    ['at'=>'2026-12-21T10:00:00+07:00', 'status'=>'boosted', 'selected'=>['item_id'=>1, 'name'=>'Stiker lama']],
    ['at'=>'2026-12-22T09:00:00+07:00', 'status'=>'preview', 'selected'=>[['item_id'=>2, 'name'=>'Stiker preview']]],
    ['at'=>'2026-12-22T10:00:00+07:00', 'status'=>'failed', 'selected'=>[['item_id'=>3, 'name'=>'Sticker baru'], ['item_id'=>4, 'name'=>'Planner']], 'boosted_item_ids'=>[3]],
], $today);
if ($history !== ['boosted'=>[1=>true, 3=>true], 'sticker_today'=>true]) throw new RuntimeException('Historical success import failed.');
$tomorrow = ShopeeBoostService::history([
    ['at'=>'2026-12-22T16:59:00Z', 'status'=>'boosted', 'selected'=>[['item_id'=>1, 'name'=>'STIKER']]],
], '2026-12-23');
if ($tomorrow['sticker_today'] || empty($tomorrow['boosted'][1])) throw new RuntimeException('WIB midnight must reset group quota but preserve product exclusion.');
$policy = new ShopeeBoostService(static function($method, $path, $query, $body): array {
    if ($method === 'POST') throw new RuntimeException('Preview unexpectedly sent a boost.');
    if (str_ends_with($path, '/get_item_list')) return ['response'=>['item'=>array_map(fn($id)=>['item_id'=>$id], range(1, 6)), 'has_next_page'=>false]];
    return ['response'=>['item_list'=>array_map(fn($id)=>['item_id'=>$id, 'item_name'=>$id <= 3 ? 'Stiker '.$id : 'Planner '.$id, 'item_status'=>'NORMAL', 'stock_info_v2'=>['summary_info'=>['total_available_stock'=>1]]], range(1, 6))]];
});
for ($attempt=0; $attempt<20; $attempt++) {
    $selection = $policy->run(false, ['boosted'=>[4=>true], 'sticker_today'=>false])['selected'];
    $stickers = array_filter($selection, [ShopeeBoostService::class, 'isSticker']);
    if (count($selection) !== 4 || count($stickers) !== 1 || $selection[3]['item_id'] !== 4) throw new RuntimeException('Fallback must fill only after initial selection, with one sticker maximum.');
}
$selection = $policy->run(false, ['boosted'=>[4=>true], 'sticker_today'=>true])['selected'];
$chosenIds = array_column($selection, 'item_id'); sort($chosenIds);
if ($chosenIds !== [4,5,6]) throw new RuntimeException('Daily sticker quota or fallback uniqueness failed.');
$selection = $policy->run(false, ['boosted'=>array_fill_keys(range(1,6), true)])['selected'];
$chosenIds = array_column($selection, 'item_id'); sort($chosenIds);
if ($chosenIds !== [4,5,6]) throw new RuntimeException('Exhausted catalog must use only planner fallback.');
foreach (['Loose Leaf A5', 'Loose-leaf A6', 'Looseleaf', 'Monthly Planner'] as $name) {
    if (!ShopeeBoostService::isFallback(['name'=>$name])) throw new RuntimeException('Missing fallback group: '.$name);
}
foreach (['Stiker Planner', 'Sticker Loose Leaf', 'Ring Binder', 'Cover', 'RING BINDER BULAT 25MM (6 Pcs) - Ring Buka Tutup Silver untuk Planner 6 Lubang Scrapbook'] as $name) {
    if (ShopeeBoostService::isFallback(['name'=>$name])) throw new RuntimeException('Invalid fallback group: '.$name);
}
$variantCalls = []; $variantWrites = 0; $invalidVariants = false;
$variants = new ShopeeBoostService(static function($method, $path, $query, $body) use (&$variantCalls, &$variantWrites, &$invalidVariants): array {
    if (str_ends_with($path, '/get_item_list')) return ['response'=>['item'=>array_map(fn($id)=>['item_id'=>$id], range(1, 6)), 'has_next_page'=>false]];
    if (str_ends_with($path, '/get_item_base_info')) return ['response'=>['item_list'=>array_map(fn($id)=>[
        'item_id'=>$id, 'item_name'=>'Loose Leaf '.$id, 'item_status'=>'NORMAL', 'has_model'=>true,
        // A stale positive parent total must not override sold-out variations.
        'stock_info_v2'=>$id === 6 ? ['summary_info'=>['total_available_stock'=>99]] : null,
    ], range(1, 6))]];
    if (str_ends_with($path, '/get_model_list')) {
        $variantCalls[] = $query['item_id'];
        if ($invalidVariants) return ['response'=>[]];
        return ['response'=>['model'=>[
            ['stock_info_v2'=>['summary_info'=>['total_available_stock'=>0]]],
            ['stock_info_v2'=>['summary_info'=>['total_available_stock'=>$query['item_id'] <= 4 ? 3 : 0]]],
        ]]];
    }
    $variantWrites++;
    $ids = $body['item_id_list']; sort($ids);
    if ($ids !== [1,2,3,4]) throw new RuntimeException('Variant selection must boost four distinct in-stock parent listings.');
    return ['response'=>['success_list'=>['item_id_list'=>$ids]]];
});
$preview = $variants->run(false, ['boosted'=>array_fill_keys(range(1,6), true)]);
$previewIds = array_column($preview['selected'], 'item_id'); sort($previewIds);
if ($previewIds !== [1,2,3,4] || $variantCalls !== range(1,6) || $variantWrites !== 0) throw new RuntimeException('Planner fallback must include in-stock variations without sending boosts.');
if ($variants->run(true)['status'] !== 'boosted' || $variantWrites !== 1) throw new RuntimeException('Variant boost failed.');
$invalidVariants = true;
try {
    $variants->run(true);
    throw new LogicException('Malformed variant response must stop selection.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Invalid variant response.') throw $e;
}
if ($variantWrites !== 1) throw new RuntimeException('Malformed variant data must not send a boost.');

echo "Shopee boost tests passed\n";
