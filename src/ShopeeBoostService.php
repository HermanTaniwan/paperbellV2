<?php
declare(strict_types=1);

/** Boosts up to four distinct randomly selected, live, in-stock Shopee listings. */
final class ShopeeBoostService
{
    public function __construct(private Closure $request) {}

    public static function isSticker(array $item): bool
    {
        return preg_match('/\b(stiker|sticker|stickers)\b/iu', (string)($item['name'] ?? '')) === 1;
    }

    public static function isFallback(array $item): bool
    {
        // Accessories mentioning "untuk Planner" are not planner products.
        $productName = preg_split('/\b(untuk|for)\b/iu', (string)($item['name'] ?? ''), 2)[0];
        return !self::isSticker($item)
            && preg_match('/\b(loose[\s-]*leaf|planner)\b/iu', $productName) === 1;
    }

    /** Import confirmed successes, including the older single-product log format. */
    public static function history(array $runs, string $today): array
    {
        $boosted = []; $stickerToday = false;
        foreach ($runs as $run) {
            $selected = $run['selected'] ?? [];
            if (isset($selected['item_id'])) $selected = [$selected];
            $success = $run['status'] === 'boosted'
                ? array_column($selected, 'item_id') : ($run['boosted_item_ids'] ?? []);
            if (!$success) continue;
            $day = (new DateTimeImmutable($run['at']))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('Y-m-d');
            foreach ($success as $id) $boosted[(int)$id] = true;
            foreach ($selected as $item) {
                if ($day === $today && in_array((int)$item['item_id'], array_map('intval', $success), true) && self::isSticker($item)) $stickerToday = true;
            }
        }
        return ['boosted'=>$boosted, 'sticker_today'=>$stickerToday];
    }

    public function run(bool $send = false, array $history = []): array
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
        $eligible = []; $fallback = [];
        foreach (array_chunk(array_values($ids), 50) as $batch) {
            $data = ($this->request)('GET', '/api/v2/product/get_item_base_info', ['item_id_list'=>implode(',', $batch)], null);
            if (!is_array($data['response']['item_list'] ?? null)) throw new RuntimeException('Invalid product response.');
            foreach ($data['response']['item_list'] as $item) {
                $id = (int)($item['item_id'] ?? 0);
                if (!isset($ids[$id]) || ($item['item_status'] ?? '') !== 'NORMAL') continue;
                $stock = (int)($item['stock_info_v2']['summary_info']['total_available_stock'] ?? 0);
                if (!empty($item['has_model'])) {
                    // Variant listings omit stock at the parent level.
                    $models = ($this->request)('GET', '/api/v2/product/get_model_list', ['item_id'=>$id], null);
                    if (!is_array($models['response']['model'] ?? null)) throw new RuntimeException('Invalid variant response.');
                    $stock = 0;
                    foreach ($models['response']['model'] as $model) {
                        $stock += max(0, (int)($model['stock_info_v2']['summary_info']['total_available_stock'] ?? 0));
                    }
                }
                if ($stock > 0) {
                    $candidate = ['item_id'=>$id, 'sku'=>(string)($item['item_sku'] ?? ''), 'name'=>(string)($item['item_name'] ?? '')];
                    if (self::isFallback($candidate)) $fallback[$id] = $candidate;
                    if (!empty($history['boosted'][$id])) continue;
                    if (!empty($history['sticker_today']) && self::isSticker($candidate)) continue;
                    $eligible[$id] = $candidate;
                }
            }
        }
        $items = array_values($eligible);
        $selected = [];
        while ($items && count($selected) < 4) {
            $index = random_int(0, count($items)-1);
            $selected[] = $items[$index];
            $sticker = self::isSticker($items[$index]);
            array_splice($items, $index, 1);
            if ($sticker) $items = array_values(array_filter($items, fn(array $item): bool => !self::isSticker($item)));
        }
        foreach ($selected as $item) unset($fallback[$item['item_id']]);
        $fallback = array_values($fallback);
        while ($fallback && count($selected) < 4) {
            $index = random_int(0, count($fallback)-1);
            $selected[] = $fallback[$index];
            array_splice($fallback, $index, 1);
        }
        if (!$selected) return ['status'=>'skipped', 'reason'=>'No eligible products or live in-stock loose leaf/planner fallback.'];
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
