<?php
declare(strict_types=1);

final class OrderReturnNotifications
{
    public static function collect(array &$state, array $rows, string $provider='shopee'): void
    {
        foreach ($rows as $row) {
            $sn = trim((string)($row[$provider==='tiktok'?'return_id':'return_sn'] ?? ''));
            $order = trim((string)($row[$provider==='tiktok'?'order_id':'order_sn'] ?? ''));
            if ($sn === '' || $order === '') throw new RuntimeException('Invalid return record.');
            $item = ['notification_id'=>hash('sha256', $provider.':'.$sn), 'return_sn'=>$sn,'provider'=>$provider,
                'order_sn'=>($provider==='tiktok'?'TIKTOK:':'').$order, 'status'=>(string)($row[$provider==='tiktok'?'return_status':'status'] ?? 'UNKNOWN'),
                'createdAt'=>(int)($row['create_time'] ?? 0),
                'url'=>self::sellerUrl($provider)];
            $id = $item['notification_id'];
            $state['records'][$id] = $item;
            if (!isset($state['sent'][$id])) $state['pending'][$id] = $item;
        }
    }

    public static function sellerUrl(string $provider): string
    {
        return $provider==='tiktok'?'https://seller-id.tokopedia.com/order/return':'https://seller.shopee.co.id/portal/sale/return';
    }

    public static function emailText(array $items): string
    {
        $text = "Retur / pengembalian dana Paperbell\n\n";
        foreach ($items as $item) {
            $text .= 'Order: '.$item['order_sn']."\nRetur: ".$item['return_sn']."\nStatus: ".$item['status']."\n".$item['url']."\n\n";
        }
        return $text."Periksa rincian dan tenggat penanganan di Seller Centre.\nDikirim otomatis oleh server Paperbell.\n";
    }
}
