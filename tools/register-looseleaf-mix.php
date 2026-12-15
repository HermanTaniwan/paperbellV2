<?php
declare(strict_types=1);

// Dry run by default. This command never creates print jobs or marketplace listings.
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$root=dirname(__DIR__);
require_once $root.'/src/Database.php';
require_once $root.'/src/HostPathResolver.php';
require_once $root.'/src/LooseleafMixService.php';
$config=require $root.'/config.php';
$db=Database::mysql($config['mysql']);
$service=new LooseleafMixService($db,$root,$config['printing']['python'],new HostPathResolver($config['paths']??[]));
$catalog=$service->catalog();
$apply=in_array('--apply',$argv,true);
$only=null;
foreach($argv as $argument)if(str_starts_with($argument,'--sku='))$only=substr($argument,6);
foreach($argv as $argument)if(str_starts_with($argument,'--code=')){
    $code=substr($argument,7);
    $catalog['items']=array_filter($catalog['items'],static fn($entry)=>$entry['mapping']['product_code']===$code);
    if(!$catalog['items'])throw new RuntimeException('Kode produk Mix tidak tersedia: '.$code);
}
if($only!==null){
    if(!isset($catalog['items'][$only]))throw new RuntimeException('SKU Mix tidak tersedia: '.$only);
    $catalog['items']=[$only=>$catalog['items'][$only]];
}
$fields=['sku_id','product_name','variation_name','group_name','product_code','variant_1','variant_2','duplex','paper','page_from','page_to','copies','file_path','parent_sku','variation','printer','search_product','search_variant','search_alias'];
$report=['apply'=>$apply,'eligible'=>count($catalog['items']),'registered'=>0,'skipped'=>$catalog['skipped'],'failed'=>[],'items'=>[]];
$ready=[];$before=[];
$find=$db->prepare('SELECT * FROM data_mappings WHERE sku_id=?');
$aliasFind=$db->prepare('SELECT * FROM mapping_aliases WHERE alias_key=?');
foreach($catalog['items'] as $sku=>$entry){
    try{
        $find->execute([$sku]);$existing=$find->fetch();
        if($existing&&(!LooseleafMixService::isMix($existing)||!str_contains(str_replace('\\','/',$existing['file_path']),'/storage/bundles/looseleaf-mix/')))
            throw new RuntimeException('SKU sudah digunakan mapping lain');
        $aliasFind->execute([strtolower($sku)]);$alias=$aliasFind->fetch();
        if($alias&&(int)$alias['mapping_id']!==(int)($existing['id']??0))throw new RuntimeException('Alias SKU sudah digunakan mapping lain');
        $mapping=$apply?$service->build($entry):$entry['mapping'];
        $report['items'][]=['sku'=>$sku,'variation'=>$mapping['variation_name'],'sheets'=>$mapping['page_to']/2,'components'=>array_column($entry['components'],'sku_id'),'pdf'=>$apply?$mapping['file_path']:null];
        if($apply){$ready[]=array_intersect_key($mapping,array_flip($fields));$before[]=['sku'=>$sku,'mapping'=>$existing?:null,'alias'=>$alias?:null];}
    }catch(Throwable $error){$report['failed'][]=['sku'=>$sku,'reason'=>$error->getMessage()];}
}
if($apply&&$ready){
    $directory=$root.'/storage/bundles/looseleaf-mix';
    $backup=$directory.'/before-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
    if(file_put_contents($backup,json_encode($before,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),LOCK_EX)===false)throw new RuntimeException('Backup mapping gagal');
    $db->beginTransaction();
    try{
        $snapshots=array_column($before,null,'sku');
        $lockedFind=$db->prepare('SELECT * FROM data_mappings WHERE sku_id=? FOR UPDATE');
        $lockedAlias=$db->prepare('SELECT * FROM mapping_aliases WHERE alias_key=? FOR UPDATE');
        foreach($ready as $mapping){
            $lockedFind->execute([$mapping['sku_id']]);$existing=$lockedFind->fetch();
            $lockedAlias->execute([strtolower($mapping['sku_id'])]);$currentAlias=$lockedAlias->fetch();
            $snapshot=$snapshots[$mapping['sku_id']];
            if(($existing?:null)!==$snapshot['mapping']||($currentAlias?:null)!==$snapshot['alias'])
                throw new RuntimeException('Mapping atau alias berubah saat PDF dibuat; jalankan ulang: '.$mapping['sku_id']);
            $fieldsNow=array_keys($mapping);
            if($existing){
                $sets=implode(',',array_map(static fn($field)=>$field.'=?',$fieldsNow));
                $db->prepare("UPDATE data_mappings SET {$sets} WHERE id=?")->execute([...array_values($mapping),$existing['id']]);
                $id=$existing['id'];
            }else{
                $names=implode(',',$fieldsNow);$marks=implode(',',array_fill(0,count($fieldsNow),'?'));
                $db->prepare("INSERT INTO data_mappings({$names},imported_at) VALUES({$marks},?)")->execute([...array_values($mapping),time()]);
                $id=$db->lastInsertId();
            }
            // Only the distinct Mix SKU is an alias. Parent SKUs are shared by ordinary variants.
            $db->prepare('INSERT INTO mapping_aliases(alias_key,mapping_id) VALUES(?,?) ON DUPLICATE KEY UPDATE mapping_id=VALUES(mapping_id)')->execute([strtolower($mapping['sku_id']),$id]);
            $report['registered']++;
        }
        $db->commit();
    }catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
    foreach(['order-mapping-cache.json','order-file-availability-cache.json'] as $file)if(is_file($root.'/storage/'.$file))unlink($root.'/storage/'.$file);
    $report['backup']=$backup;
    file_put_contents($directory.'/last-registration.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),LOCK_EX);
}
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
exit($report['failed']?1:0);
