<?php
declare(strict_types=1);

// Dry run by default. Explicit --apply adds Mix to the selected existing listings.
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$root=dirname(__DIR__);$config=require $root.'/config.php';
foreach(['Database','OAuthVault','MarketplaceOAuthService','MarketplaceProductClient','MarketplaceMixPlan'] as $class)require_once $root.'/src/'.$class.'.php';
$options=getopt('',['snapshot:','provider:','code:','stock:','apply']);
$snapshot=(string)($options['snapshot']??'');
if(!is_file($snapshot))throw new InvalidArgumentException('--snapshot JSON wajib tersedia');
$stock=filter_var($options['stock']??null,FILTER_VALIDATE_INT);
if($stock===false||$stock<0)throw new InvalidArgumentException('--stock harus bilangan bulat nonnegatif');
$provider=(string)($options['provider']??'all');$only=(string)($options['code']??'');$apply=isset($options['apply']);
if(!in_array($provider,['all','shopee','tiktok'],true)||($only!==''&&!isset(MarketplaceMixPlan::PREFIXES[$only])))throw new InvalidArgumentException('Provider/kode produk tidak didukung');
$snapshotData=json_decode((string)file_get_contents($snapshot),true,512,JSON_THROW_ON_ERROR);
$db=Database::mysql($config['mysql']);$mappings=[];
foreach($db->query("SELECT * FROM data_mappings WHERE group_name='L' AND variant_2='MIX' AND product_code<>'CHR'")->fetchAll() as $row)$mappings[$row['sku_id']]=$row;
$oauth=new MarketplaceOAuthService($db,new OAuthVault($config['oauth']['key_file']),$config['oauth']);$client=new MarketplaceProductClient($oauth);
$directory=$root.'/storage/bundles/looseleaf-mix/marketplace-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
if(!mkdir($directory,0775,true)&&!is_dir($directory))throw new RuntimeException('Folder audit gagal dibuat');
$save=static function(string $file,array $data)use($directory):void{if(file_put_contents($directory.'/'.$file,json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Audit gagal disimpan');};
$results=['apply'=>$apply,'stock'=>$stock,'products'=>[],'audit'=>$directory];
foreach(['shopee','tiktok'] as $platform){
    if($provider!=='all'&&$provider!==$platform)continue;
    foreach($snapshotData[$platform]??[] as $id=>$cached){
        $code=false;
        if($platform==='shopee')$code=array_search($cached['item']['item_sku']??'',MarketplaceMixPlan::PREFIXES,true);
        else foreach(MarketplaceMixPlan::PREFIXES as $candidate=>$prefix)if(str_starts_with((string)($cached['skus'][0]['seller_sku']??''),$prefix))$code=$candidate;
        if($code===false||($only!==''&&$only!==$code))continue;
        $label=$platform.'-'.$code.'-'.$id;$result=['provider'=>$platform,'code'=>$code,'product_id'=>(string)$id];
        try{
            $current=$cached;
            if($apply){
                if($platform==='shopee'){
                    $item=$client->request('shopee','GET','/api/v2/product/get_item_base_info',['item_id_list'=>(string)$id])['response']['item_list'][0]??[];
                    $models=$client->request('shopee','GET','/api/v2/product/get_model_list',['item_id'=>(int)$id])['response']??[];
                    $current=['item'=>$item,'models'=>$models];
                }else{
                    $data=$client->request('tiktok','GET','/product/202309/products/'.$id)['data']??[];$current=$data['product']??$data;
                    if(($current['audit']['status']??'')==='AUDITING'){
                        $data=$client->request('tiktok','GET','/product/202309/products/'.$id,['return_under_review_version'=>'true'])['data']??[];
                        $current=$data['product']??$data;
                    }
                }
            }
            $plan=$platform==='shopee'?MarketplaceMixPlan::shopee($code,$current,$mappings,$stock):MarketplaceMixPlan::tiktok($code,$current,$mappings,$stock);
            $save($label.'-before.json',$current);$save($label.'-plan.json',$plan);
            $result+=['existing'=>count($plan['existing_ids']),'added'=>count($plan['add']),'expected_mix'=>count($plan['expected']),'status'=>$apply?'unchanged':'planned'];
            if(!$apply){$result['new_variants']=array_map(static fn($v)=>array_intersect_key($v,array_flip(['model_sku','seller_sku','original_price','price','seller_stock','inventory'])),$plan['add']);}
            else{
                // Validate aliases before touching the listing, never bind a shared parent SKU.
                if($platform==='shopee')foreach(array_keys($plan['expected']) as $sku){
                    if(!isset($mappings[$sku]))throw new RuntimeException('Mapping Mix berubah');
                    $check=$db->prepare('SELECT mapping_id FROM mapping_aliases WHERE alias_key=?');$check->execute([strtolower($sku)]);$owner=$check->fetchColumn();
                    if($owner!==false&&(int)$owner!==(int)$mappings[$sku]['id'])throw new RuntimeException('Alias SKU sudah digunakan: '.$sku);
                }
                if($platform==='shopee'){
                    if($plan['tier_update']!==null)$save($label.'-tier-response.json',$client->request('shopee','POST','/api/v2/product/update_tier_variation',[],$plan['tier_update']));
                    if($plan['add'])$save($label.'-add-response.json',$client->request('shopee','POST','/api/v2/product/add_model',[],['item_id'=>(int)$id,'model_list'=>$plan['add']]));
                }elseif($plan['add'])$save($label.'-edit-response.json',$client->request('tiktok','POST','/product/202509/products/'.$id.'/partial_edit',[],$plan['body']));
                $missing=[];$confirmed=[];$after=[];$underReview=false;
                for($attempt=0;$attempt<4;$attempt++){
                    if($platform==='shopee'){
                        $after=$client->request('shopee','GET','/api/v2/product/get_model_list',['item_id'=>(int)$id])['response']??[];$rows=$after['model']??[];
                        $afterIds=array_column($rows,'model_id');$expected=array_keys($plan['expected']);$keyField='model_sku';
                    }else{
                        $data=$client->request('tiktok','GET','/product/202309/products/'.$id)['data']??[];$after=$data['product']??$data;$rows=$after['skus']??[];
                        $liveKeys=array_column($rows,'seller_sku');
                        if(array_diff($plan['expected'],$liveKeys)){
                            $data=$client->request('tiktok','GET','/product/202309/products/'.$id,['return_under_review_version'=>'true'])['data']??[];
                            $review=$data['product']??$data;
                            if(!array_diff($plan['expected'],array_column($review['skus']??[],'seller_sku'))){$after=$review;$rows=$after['skus'];$underReview=true;}
                        }
                        $afterIds=array_column($rows,'id');$expected=$plan['expected'];$keyField='seller_sku';
                    }
                    if(array_diff(array_map('strval',$plan['existing_ids']),array_map('strval',$afterIds)))throw new RuntimeException('Verifikasi gagal: ID varian lama tidak lengkap');
                    $confirmed=[];foreach($rows as $row)$confirmed[(string)($row[$keyField]??'')]=$row;
                    $missing=array_values(array_diff($expected,array_keys($confirmed)));
                    if(!$missing)break;
                    if($attempt<3)sleep(2);
                }
                $save($label.'-after.json',$after);
                $result['missing']=$missing;$result['status']=$missing?'accepted_pending':($underReview?'verified_under_review':'verified');
                $result['total_after']=count($rows);
                if($platform==='shopee'){
                    $db->beginTransaction();
                    try{
                        foreach($expected as $sku){
                            if(!isset($confirmed[$sku]))continue;
                            $model=$confirmed[$sku];
                            if($model['tier_index']!==$plan['expected'][$sku])throw new RuntimeException('Posisi Mix tidak sesuai SKU: '.$sku);
                            $alias='shopee:'.$id.':'.$model['model_id'];$check=$db->prepare('SELECT mapping_id FROM mapping_aliases WHERE alias_key=? FOR UPDATE');$check->execute([$alias]);$owner=$check->fetchColumn();
                            if($owner!==false&&(int)$owner!==(int)$mappings[$sku]['id'])throw new RuntimeException('Alias identitas dipakai mapping lain');
                            $db->prepare('INSERT IGNORE INTO mapping_aliases(alias_key,mapping_id) VALUES(?,?)')->execute([$alias,$mappings[$sku]['id']]);
                        }
                        $db->commit();
                    }catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
                    $cache=$root.'/storage/order-mapping-cache.json';if(is_file($cache))unlink($cache);
                }
            }
        }catch(Throwable $error){$result['status']='failed';$result['error']=$error->getMessage();}
        $results['products'][]=$result;$save('summary.json',$results);
        fwrite(STDERR,$label.' '.$result['status'].(isset($result['error'])?' '.$result['error']:'').PHP_EOL);
    }
}
echo json_encode($results,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
exit(count(array_filter($results['products'],static fn($r)=>$r['status']==='failed'))?1:0);
