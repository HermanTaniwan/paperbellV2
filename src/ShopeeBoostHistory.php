<?php
declare(strict_types=1);

/** Shared, locked storage for the scheduled booster and its in-app history. */
final class ShopeeBoostHistory
{
    public function __construct(private string $path) {}

    public static function cutoff(DateTimeImmutable $now): DateTimeImmutable
    {
        $now = $now->setTimezone(new DateTimeZone('Asia/Jakarta'));
        $month = $now->modify('first day of this month')->modify('-1 month');
        return $month->setDate((int)$month->format('Y'), (int)$month->format('m'), min((int)$now->format('j'), (int)$month->format('t')));
    }

    /** Prunes expired records on both reads and writes using the same file lock. */
    public function runs(?array $append = null, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $cutoff = self::cutoff($now);
        $dir = dirname($this->path);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create boost history directory.');
        $file = fopen($this->path, 'c+');
        if (!$file) throw new RuntimeException('Cannot open boost history.');
        try {
            if (!flock($file, LOCK_EX)) throw new RuntimeException('Cannot lock boost history.');
            $runs = []; $changed = false;
            while (($line = fgets($file)) !== false) {
                if (trim($line) === '') continue;
                $run = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($run) || empty($run['at']) || !is_string($run['at']) || !isset($run['status'])) throw new RuntimeException('Invalid boost history record.');
                if (new DateTimeImmutable($run['at']) < $cutoff) { $changed = true; continue; }
                $runs[] = $run;
            }
            if (!feof($file)) throw new RuntimeException('Cannot read boost history.');
            if ($append !== null) { $runs[] = $append; $changed = true; }
            if ($changed) {
                $content = '';
                foreach ($runs as $run) $content .= json_encode($run, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
                rewind($file);
                $length = strlen($content); $written = 0;
                while ($written < $length) {
                    $bytes = fwrite($file, substr($content, $written));
                    if ($bytes === false || $bytes === 0) throw new RuntimeException('Cannot write boost history.');
                    $written += $bytes;
                }
                if (!ftruncate($file, $length) || !fflush($file)) throw new RuntimeException('Cannot save boost history.');
            }
            return $runs;
        } finally { fclose($file); }
    }

    public function overview(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $items = [];
        foreach ($this->runs(null, $now) as $run) {
            $selected = $run['selected'] ?? [];
            if (isset($selected['item_id'])) $selected = [$selected];
            $ids = ($run['status'] ?? '') === 'boosted' ? array_column($selected, 'item_id') : ($run['boosted_item_ids'] ?? []);
            $ids = array_map('strval', $ids);
            foreach ($selected as $product) {
                if (!in_array((string)($product['item_id'] ?? ''), $ids, true)) continue;
                $items[] = ['at'=>$run['at'], 'item_id'=>(string)$product['item_id'], 'name'=>(string)($product['name'] ?? ''), 'sku'=>(string)($product['sku'] ?? '')];
            }
        }
        usort($items, static fn(array $a, array $b): int => strtotime($b['at']) <=> strtotime($a['at']));
        return ['items'=>$items, 'from'=>self::cutoff($now)->format(DATE_ATOM), 'to'=>$now->format(DATE_ATOM)];
    }
}
