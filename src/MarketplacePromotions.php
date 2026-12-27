<?php
declare(strict_types=1);

final class MarketplacePromotions
{
    /** Read the current Drive snapshot on every request; missing records stay unknown. */
    public static function load(string $publishPath): array
    {
        $publish = self::readJson($publishPath);
        $csvPath = $publish['csv_path'] ?? null;
        if (!is_string($csvPath) || trim($csvPath) === '' || str_contains($csvPath, '://')) return [];
        $data = self::readJson(dirname(str_replace('\\', '/', $csvPath)).'/marketplace-promotions.json');
        if (($data['schema_version'] ?? null) !== 1 || ($data['timezone'] ?? null) !== 'Asia/Jakarta'
            || !is_array($data['days'] ?? null) || !array_is_list($data['days'])) return [];
        $lookup = [];
        foreach ($data['days'] as $row) {
            if (!is_array($row)) continue;
            $date = $row['date'] ?? '';
            if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) continue;
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date
                || !in_array($row['marketplace'] ?? null, ['shopee', 'tiktok'], true)
                || !in_array($row['level'] ?? null, ['special', 'normal', 'unknown'], true)
                || !in_array($row['status'] ?? null, ['observed', 'scheduled'], true)) continue;
            $entry = ['level' => $row['level'], 'status' => $row['status']];
            foreach (['title', 'detail', 'observed_at', 'source', 'eligibility'] as $field) {
                $entry[$field] = is_string($row[$field] ?? null) ? $row[$field] : '';
            }
            $lookup[$date][$row['marketplace']][] = $entry;
        }
        return $lookup;
    }

    private static function readJson(string $path): array
    {
        try {
            $raw = @file_get_contents($path);
        } catch (ValueError $error) {
            return [];
        }
        if ($raw === false) return [];
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }
}
