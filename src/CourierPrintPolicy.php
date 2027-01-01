<?php
declare(strict_types=1);

final class CourierPrintPolicy
{
    private const KEYS = ['shipping_carrier','shipping_provider_name','shipping_provider','courier_name','courier','logistics_service_name','logistics_service','delivery_service_name','delivery_service'];

    public static function names(string $rawJson): array
    {
        $raw=json_decode($rawJson,true);
        if(!is_array($raw))return [];
        $names=[];
        $visit=function(array $value)use(&$visit,&$names):void{
            foreach(self::KEYS as $key)if(isset($value[$key])&&(is_string($value[$key])||is_numeric($value[$key]))&&trim((string)$value[$key])!=='')$names[]=trim((string)$value[$key]);
            foreach($value as $child)if(is_array($child))$visit($child);
        };
        $visit($raw);
        return array_values(array_unique($names));
    }

    public static function warning(string $rawJson): string
    {
        foreach(self::names($rawJson) as $name){
            $normalized=preg_replace('/[^a-z0-9]/','',strtolower($name));
            $brand=str_contains($normalized,'jnt')||str_contains($normalized,'jt')?'J&T':(str_contains($normalized,'spx')||str_contains($normalized,'shopeeexpress')||str_contains($normalized,'shopeexpress')?'SPX':'');
            if($brand!=='')return 'Kurir '.$brand.' terdeteksi. Cetak item dan resi diblokir.';
        }
        return '';
    }

    public static function assertOrderAllowed(PDO $db,string $orderSn): void
    {
        $stmt=$db->prepare('SELECT raw_json FROM orders WHERE order_sn=?');
        $stmt->execute([$orderSn]);
        $warning=self::warning((string)($stmt->fetchColumn()?:''));
        if($warning!==''&&!self::isUnblocked($db,$orderSn))throw new RuntimeException($warning);
    }

    private static function overrideKey(string $orderSn): string
    {
        return 'courier_unblock:'.hash('sha256',$orderSn);
    }

    public static function isUnblocked(PDO $db,string $orderSn): bool
    {
        $stmt=$db->prepare('SELECT meta_value FROM app_meta WHERE meta_key=?');
        $stmt->execute([self::overrideKey($orderSn)]);
        return $stmt->fetchColumn()!==false;
    }

    public static function unblockedOrders(PDO $db): array
    {
        $orders=[];
        $stmt=$db->query("SELECT meta_value FROM app_meta WHERE meta_key LIKE 'courier_unblock:%'");
        foreach($stmt->fetchAll(PDO::FETCH_COLUMN) as $value){
            $entry=json_decode((string)$value,true);
            if(is_array($entry)&&isset($entry['order_sn']))$orders[(string)$entry['order_sn']]=true;
        }
        return $orders;
    }

    public static function unblock(PDO $db,string $orderSn,string $user): void
    {
        if(trim($orderSn)==='')throw new InvalidArgumentException('Order SN wajib diisi.');
        $stmt=$db->prepare('SELECT raw_json FROM orders WHERE order_sn=?');
        $stmt->execute([$orderSn]);$raw=$stmt->fetchColumn();
        if($raw===false)throw new InvalidArgumentException('Order tidak ditemukan.');
        if(self::warning((string)$raw)==='')throw new InvalidArgumentException('Order ini tidak diblokir karena kurir.');
        $stmt=$db->prepare('REPLACE INTO app_meta(meta_key,meta_value) VALUES(?,?)');
        $stmt->execute([self::overrideKey($orderSn),json_encode(['order_sn'=>$orderSn,'unblocked_by'=>$user,'unblocked_at'=>time()],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    }

    public static function assertJobAllowed(PDO $db,array $job): void
    {
        if(in_array($job['job_type']??'',['product','label'],true)&&trim((string)($job['order_sn']??''))!=='')self::assertOrderAllowed($db,(string)$job['order_sn']);
    }
}
