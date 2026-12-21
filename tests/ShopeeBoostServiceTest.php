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
echo "Shopee boost tests passed\n";
