<?php
declare(strict_types=1);

// Matcha already has 96 variants; Shopee rejects the 120-variant expansion.
// Create one dedicated Mix listing, initially unlisted, with durable resume state.
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$root=dirname(__DIR__);$config=require $root.'/config.php';
foreach(['Database','OAuthVault','MarketplaceOAuthService','MarketplaceProductClient','MarketplaceMixPlan'] as $class)require_once $root.'/src/'.$class.'.php';
$options=getopt('',['stock:','apply']);$stock=filter_var($options['stock']??null,FILTER_VALIDATE_INT);
if($stock===false||$stock<0)throw new InvalidArgumentException('--stock harus bilangan bulat nonnegatif');
$apply=isset($options['apply']);$db=Database::mysql($config['mysql']);
$oauth=new MarketplaceOAuthService($db,new OAuthVault($config['oauth']['key_file']),$config['oauth']);$api=new MarketplaceProductClient($oauth);
$sourceId=52754028188;
$sourceItem=$api->request('shopee','GET','/api/v2/product/get_item_base_info',['item_id_list'=>(string)$sourceId])['response']['item_list'][0]??[];
$sourceModels=$api->request('shopee','GET','/api/v2/product/get_model_list',['item_id'=>$sourceId])['response']??[];
$mappings=[];foreach($db->query("SELECT * FROM data_mappings WHERE group_name='L' AND product_code='MAT' AND variant_2='MIX'")->fetchAll() as $row)$mappings[$row['sku_id']]=$row;
$sourcePlan=MarketplaceMixPlan::shopee('MAT',['item'=>$sourceItem,'models'=>$sourceModels],$mappings,$stock);
if(count($sourceModels['model'])+count($sourcePlan['add'])<=100)throw new RuntimeException('Listing terpisah tidak diperlukan');
$tiers=$sourcePlan['tier_update']['tier_variation']??$sourceModels['tier_variation'];
$newTiers=[$tiers[0],['name'=>'Ukuran','option_list'=>array_map(static fn($label)=>['option'=>$label],array_values(MarketplaceMixPlan::SIZES))]];
$models=[];foreach($sourcePlan['add'] as $model){$size=MarketplaceMixPlan::size($tiers[1]['option_list'][$model['tier_index'][1]]['option']);$model['tier_index'][1]=array_search($size,array_keys(MarketplaceMixPlan::SIZES),true);$models[]=$model;}
if(count($models)!==24||count($mappings)!==24)throw new RuntimeException('Seluruh 24 pilihan Matcha Mix wajib siap');
$body=['item_name'=>'MATCHA MIX 20 Lembar - Refill Loose Leaf A5 B5 Dot Grid Garis Polos Bolak Balik Paperbell',
    'description'=>"MATCHA MIX - 1 pak isi 20 lembar, cetak 2 sisi / bolak-balik.\nSetiap pak berisi 5 lembar Dot, 5 lembar Grid, 5 lembar Garis, dan 5 lembar Polos dengan desain Matcha yang sama.\nPilih desain Matcha A-H dan ukuran/lubang: A5 20 lubang, A5 6 lubang, atau B5 26 lubang.\n\n".$sourceItem['description'],
    'description_type'=>'normal','item_sku'=>'LMATMIX','item_status'=>'UNLIST','category_id'=>$sourceItem['category_id'],
    'original_price'=>min(array_column($models,'original_price')),'weight'=>(float)$sourceItem['weight'],'dimension'=>$sourceItem['dimension'],
    'condition'=>$sourceItem['condition'],'brand'=>$sourceItem['brand'],'image'=>['image_id_list'=>$sourceItem['image']['image_id_list']],
    'pre_order'=>$sourceItem['pre_order'],'seller_stock'=>[['stock'=>0]],'logistic_info'=>[],'attribute_list'=>[]];
foreach($sourceItem['logistic_info'] as $logistic)$body['logistic_info'][]=array_intersect_key($logistic,array_flip(['logistic_id','enabled','is_free']));
foreach($sourceItem['attribute_list'] as $attribute)$body['attribute_list'][]=['attribute_id'=>$attribute['attribute_id'],'attribute_value_list'=>array_map(static fn($v)=>array_intersect_key($v,array_flip(['value_id','original_value_name','value_unit'])),$attribute['attribute_value_list'])];
$base=$root.'/storage/bundles/looseleaf-mix';
$audit=$base.'/matcha-listing-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));if(!mkdir($audit,0775,true))throw new RuntimeException('Folder audit gagal dibuat');
$save=static function(string $name,array $value)use($audit):void{if(file_put_contents($audit.'/'.$name,json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Audit gagal disimpan');};
$save('source-before.json',['item'=>$sourceItem,'models'=>$sourceModels]);$save('create-request.json',$body);$save('models-request.json',['tier_variation'=>$newTiers,'model'=>$models]);
if(!$apply){echo json_encode(['apply'=>false,'models'=>count($models),'stock'=>$stock,'title'=>$body['item_name'],'audit'=>$audit],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;exit;}
$statePath=$base.'/shopee-matcha-mix-listing.json';$lock=fopen($statePath.'.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('Kunci listing tidak tersedia');
$state=is_file($statePath)?json_decode((string)file_get_contents($statePath),true,512,JSON_THROW_ON_ERROR):[];
$writeState=static function()use(&$state,$statePath):void{if(file_put_contents($statePath,json_encode($state,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Status listing gagal disimpan');};
try{
    if(empty($state['item_id'])){
        // Refuse an accidental duplicate after a process failure by recording the intent first.
        if(($state['stage']??'')==='create_submitted')throw new RuntimeException('Hasil pembuatan sebelumnya belum pasti; periksa katalog sebelum mengulang');
        $state=['stage'=>'create_submitted','source_item_id'=>$sourceId,'audit'=>$audit];$writeState();
        $created=$api->request('shopee','POST','/api/v2/product/add_item',[],$body);$save('create-response.json',$created);
        $id=(int)($created['response']['item_id']??0);if($id<=0)throw new RuntimeException('Shopee tidak mengembalikan ID produk');
        $state['item_id']=$id;$state['stage']='created_unlisted';$writeState();
    }
    $id=(int)$state['item_id'];
    $item=$api->request('shopee','GET','/api/v2/product/get_item_base_info',['item_id_list'=>(string)$id])['response']['item_list'][0]??[];
    if(($item['item_sku']??'')!=='LMATMIX'||($state['source_item_id']??0)!==$sourceId)throw new RuntimeException('Identitas listing Mix tidak sesuai');
    if(empty($item['has_model'])){
        $request=['item_id'=>$id,'tier_variation'=>$newTiers,'model'=>$models];$save('init-request.json',$request);
        $save('init-response.json',$api->request('shopee','POST','/api/v2/product/init_tier_variation',[],$request));
        $state['stage']='models_created';$writeState();
    }
    $after=[];$bySku=[];
    for($attempt=0;$attempt<4;$attempt++){
        $after=$api->request('shopee','GET','/api/v2/product/get_model_list',['item_id'=>$id])['response']??[];
        $bySku=[];foreach($after['model']??[] as $row)if(isset($row['model_sku']))$bySku[$row['model_sku']]=$row;
        if(!array_diff(array_keys($mappings),array_keys($bySku)))break;
        if($attempt<3)sleep(2);
    }
    if(count($bySku)!==24||array_diff(array_keys($mappings),array_keys($bySku)))throw new RuntimeException('Verifikasi 24 SKU Mix belum lengkap; listing tetap belum ditayangkan');
    $save('models-after.json',$after);
    $db->beginTransaction();
    try{
        foreach($mappings as $sku=>$mapping){
            $alias='shopee:'.$id.':'.$bySku[$sku]['model_id'];$check=$db->prepare('SELECT mapping_id FROM mapping_aliases WHERE alias_key=? FOR UPDATE');$check->execute([$alias]);$owner=$check->fetchColumn();
            if($owner!==false&&(int)$owner!==(int)$mapping['id'])throw new RuntimeException('Alias model dipakai mapping lain');
            $db->prepare('INSERT IGNORE INTO mapping_aliases(alias_key,mapping_id) VALUES(?,?)')->execute([$alias,$mapping['id']]);
        }
        $db->commit();
    }catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
    $cache=$root.'/storage/order-mapping-cache.json';if(is_file($cache))unlink($cache);
    if(($item['item_status']??'')==='UNLIST')$save('activate-response.json',$api->request('shopee','POST','/api/v2/product/unlist_item',[],['item_list'=>[['item_id'=>$id,'unlist'=>false]]]));
    $current=$api->request('shopee','GET','/api/v2/product/get_item_base_info',['item_id_list'=>(string)$id])['response']['item_list'][0]??[];$save('item-after.json',$current);
    $state['stage']='submitted';$state['item_status']=$current['item_status']??'';$state['stock_requested']=$stock;$state['model_count']=24;$state['audit']=$audit;$writeState();
    echo json_encode($state,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
}finally{flock($lock,LOCK_UN);fclose($lock);}
