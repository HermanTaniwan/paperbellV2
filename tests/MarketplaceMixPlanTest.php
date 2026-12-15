<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/MarketplaceMixPlan.php';
function listingCheck(bool $value,string $message): void {if(!$value)throw new RuntimeException($message);}
$file=tempnam(sys_get_temp_dir(),'mix-plan-');if($file===false)throw new RuntimeException('Cannot create mapping fixture');
try{
    $mappings=[];foreach(MarketplaceMixPlan::SIZES as $size=>$label){$key='LGIRAMIX'.$size;$mappings[$key]=['sku_id'=>$key,'group_name'=>'L','variant_2'=>'MIX','page_to'=>40,'copies'=>1,'file_path'=>$file];}
    $options=[];$models=[];$skus=[];
    foreach(['A5'=>20,'A5H6'=>6,'B5'=>26] as $size=>$holes)foreach(['Polos','Garis','Dots','Grid'] as $type){
        $index=count($options);$label=($size==='B5'?'B5':'A5').' '.$type.' ('.$holes.' Lubang)';$options[]=['option'=>$label];
        $models[]=['model_id'=>100+$index,'tier_index'=>[0,$index],'model_sku'=>'LEGACY-'.$index,'price_info'=>[['original_price'=>$size==='B5'?18400:16300]],'stock_info_v2'=>['seller_stock'=>[['location_id'=>'IDZ','stock'=>1000]]]];
        $skus[]=['id'=>(string)(100+$index),'seller_sku'=>'LGIR-LEGACY-'.$index,'sales_attributes'=>[['id'=>'1','name'=>'Jenis','value_id'=>'2','value_name'=>'Girl A-Hijab','sku_img'=>['uri'=>'existing-image']],['id'=>'3','name'=>'Ukuran','value_id'=>(string)(200+$index),'value_name'=>$label]],'price'=>['sale_price'=>$size==='B5'?'17500':'15500','currency'=>'IDR'],'inventory'=>[['warehouse_id'=>'WH','quantity'=>1000]],'sku_weight'=>['unit'=>'KILOGRAM','value'=>'0.2']];
    }
    $catalog=['item'=>['item_id'=>123,'item_sku'=>'LGIR'],'models'=>['tier_variation'=>[['name'=>'Jenis','option_list'=>[['option'=>'Girl A-Hijab','image'=>['image_id'=>'existing-image','image_url'=>'read-only-url']]]],['name'=>'Ukuran','option_list'=>$options]],'model'=>$models]];
    $plan=MarketplaceMixPlan::shopee('GIR',$catalog,$mappings,100);
    listingCheck(count($plan['add'])===3&&count($plan['existing_ids'])===12,'Append exactly three sizes per design');
    listingCheck($plan['tier_update']['model_list']===array_map(static fn($m)=>['model_id'=>$m['model_id'],'tier_index'=>$m['tier_index']],$models),'Existing IDs and tier indices must be preserved');
    listingCheck($plan['tier_update']['tier_variation'][0]['option_list'][0]['image']===['image_id'=>'existing-image'],'Retain primary images without response-only fields');
    listingCheck(array_column($plan['add'],'original_price')===[16300,16300,18400],'Prices must follow the product and paper size');
    listingCheck($plan['add'][0]['seller_stock']===[['stock'=>100,'location_id'=>'IDZ']],'Only requested stock is assigned to new models');
    $after=$catalog;$after['models']['tier_variation']=$plan['tier_update']['tier_variation'];
    foreach($plan['add'] as $i=>$new)$after['models']['model'][]=$new+['model_id'=>300+$i];
    $again=MarketplaceMixPlan::shopee('GIR',$after,$mappings,100);
    listingCheck(!$again['add']&&$again['tier_update']===null,'Shopee publication must be idempotent');
    $bad=$catalog;$bad['models']['model'][1]['price_info'][0]['original_price']=1;
    try{MarketplaceMixPlan::shopee('GIR',$bad,$mappings,100);throw new LogicException('Inconsistent price accepted');}catch(RuntimeException $e){listingCheck(str_contains($e->getMessage(),'Harga'),'Inconsistent prices must block publication');}
    $product=['id'=>'123','skus'=>$skus];$plan=MarketplaceMixPlan::tiktok('GIR',$product,$mappings,100);
    listingCheck(count($plan['add'])===3&&count($plan['body']['skus'])===15,'TikTok payload must include every old SKU plus Mix');
    listingCheck(array_column(array_slice($plan['body']['skus'],0,12),'id')===array_column($skus,'id'),'Every existing TikTok ID must be retained');
    foreach(array_slice($plan['body']['skus'],0,12) as $old)listingCheck(!isset($old['price'])&&!isset($old['inventory']),'Existing price and stock must not be reset');
    listingCheck($plan['add'][0]['sales_attributes'][0]['sku_img']['uri']==='existing-image','Reuse the matching design image');
    listingCheck(!isset($plan['add'][0]['sales_attributes'][1]['value_id']),'New Mix values must not reuse an old value ID');
    listingCheck($plan['add'][0]['inventory']===[['warehouse_id'=>'WH','quantity'=>100]],'Use explicit new-SKU stock and existing warehouse');
    $after=$product;foreach($plan['add'] as $i=>$new)$after['skus'][]=$new+['id'=>(string)(300+$i)];
    listingCheck(!MarketplaceMixPlan::tiktok('GIR',$after,$mappings,100)['add'],'TikTok publication must be idempotent');
    $incomplete=$product;$incomplete['skus']=array_values(array_filter($skus,static fn($s)=>!str_contains($s['sales_attributes'][1]['value_name'],'(6 Lubang)')));
    $fallback=MarketplaceMixPlan::tiktok('GIR',$incomplete,$mappings,100);
    listingCheck(count($fallback['add'])===3&&$fallback['add'][1]['price']['amount']==='15500','Missing legacy six-hole choices must use the matching A5 price and weight');
    $wrong=$after;$wrong['skus'][12]['seller_sku']='LGIR-WRONG-MIX';
    try{MarketplaceMixPlan::tiktok('GIR',$wrong,$mappings,100);throw new LogicException('Mix conflict accepted');}catch(RuntimeException $e){listingCheck(str_contains($e->getMessage(),'SKU berbeda'),'Conflicting existing Mix must block publication');}
    try{MarketplaceMixPlan::shopee('CHR',$catalog,$mappings,100);throw new LogicException('Christmas accepted');}catch(RuntimeException $e){}
    echo "Marketplace Mix plans preserve IDs, images, existing prices/stocks; cover all sizes, retries, exclusions and conflicts\n";
}finally{unlink($file);}
