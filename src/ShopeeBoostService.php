<?php
declare(strict_types=1);

/** Boosts up to four distinct randomly selected, live, in-stock Shopee listings. */
final class ShopeeBoostService
{
    public function __construct(private Closure $request) {}

    public function run(bool $send = false): array
    {
        $ids = []; $offset = 0;
        for ($page = 0; ; $page++) {
            if ($page >= 1000) throw new RuntimeException('Catalog page limit reached.');
            $data = ($this->request)('GET', '/api/v2/product/get_item_list', ['offset'=>$offset, 'page_size'=>100, 'item_status'=>'NORMAL'], null);
            $data = $data['response'] ?? [];
            if (!isset($data['item']) || !is_array($data['item']) || !array_key_exists('has_next_page', $data)) throw new RuntimeException('Invalid catalog response.');
            foreach ($data['item'] as $item) {
                $id = (int)($item['item_id'] ?? 0);
                if ($id > 0) $ids[$id] = $id;
            }
            if (!$data['has_next_page']) break;
            $next = (int)($data['next_offset'] ?? 0);
            if ($next <= $offset) throw new RuntimeException('Catalog pagination did not advance.');
            $offset = $next;
        }
        $eligible = [];
        foreach (array_chunk(array_values($ids), 50) as $batch) {
            $data = ($this->request)('GET', '/api/v2/product/get_item_base_info', ['item_id_list'=>implode(',', $batch)], null);
            if (!is_array($data['response']['item_list'] ?? null)) throw new RuntimeException('Invalid product response.');
            foreach ($data['response']['item_list'] as $item) {
                $id = (int)($item['item_id'] ?? 0);
                $stock = (int)($item['stock_info_v2']['summary_info']['total_available_stock'] ?? 0);
                if (isset($ids[$id]) && ($item['item_status'] ?? '') === 'NORMAL' && $stock > 0) {
                    $eligible[$id] = ['item_id'=>$id, 'sku'=>(string)($item['item_sku'] ?? ''), 'name'=>(string)($item['item_name'] ?? '')];
                }
            }
        }
        if (!$eligible) return ['status'=>'skipped', 'reason'=>'No live in-stock products.'];
        $items = array_values($eligible);
        $selected = [];
        while ($items && count($selected) < 4) {
            $index = random_int(0, count($items)-1);
            $selected[] = $items[$index];
            array_splice($items, $index, 1);
        }
        if (!$send) return ['status'=>'preview', 'eligible'=>count($eligible), 'selected'=>$selected];
        $selectedIds = array_column($selected, 'item_id');
        $data = ($this->request)('POST', '/api/v2/product/boost_item', [], ['item_id_list'=>$selectedIds]);
        $success = $data['response']['success_list']['item_id_list'] ?? [];
        if (array_diff($selectedIds, array_map('intval', $success))) {
            return ['status'=>'failed', 'selected'=>$selected, 'boosted_item_ids'=>$success, 'failures'=>$data['response']['failure_list'] ?? [], 'reason'=>'Shopee did not confirm all boosts.'];
        }
        return ['status'=>'boosted', 'selected'=>$selected];
    }
}
