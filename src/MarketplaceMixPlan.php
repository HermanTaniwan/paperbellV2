<?php
declare(strict_types=1);

/** Append-only plans: ordinary variant IDs, prices and inventories are never rewritten. */
final class MarketplaceMixPlan
{
    public const PREFIXES=['FL1'=>'LFL1','FL2'=>'LFL2','GIR'=>'LGIR','KU2'=>'LKU2','KUC'=>'LKUC','MAT'=>'LMAT','RAB'=>'LRAB'];
    public const SIZES=['A5'=>'A5 Mix (20 Lubang)','A5H6'=>'A5 Mix (6 Lubang)','B5'=>'B5 Mix (26 Lubang)'];

    public static function design(string $value): string
    {
        if(!preg_match('/\b(?:Kucing\s*[12]?|Flower|Girl|Rabbit|Matcha)\s*([A-Z])(?:[-\s]|$)/i',$value,$match))throw new RuntimeException('Desain tidak dikenali: '.$value);
        return strtoupper($match[1]);
    }

    public static function size(string $value): string
    {
        if(preg_match('/\bB5\b.*\b26\s*Lubang/i',$value))return 'B5';
        if(preg_match('/\bA5\b.*\b20\s*Lubang/i',$value))return 'A5';
        if(preg_match('/\bA5\b.*(?<!\d)6\s*Lubang/i',$value))return 'A5H6';
        throw new RuntimeException('Ukuran/lubang tidak dikenali: '.$value);
    }

    private static function mapping(array $mappings,string $code,string $design,string $size): array
    {
        if(!isset(self::PREFIXES[$code]))throw new RuntimeException('Produk di luar cakupan Mix');
        $sku=self::PREFIXES[$code].$design.'MIX'.($code==='KU2'&&$size==='A5'?'A5H20':$size);
        $mapping=$mappings[$sku]??null;
        if(!$mapping||$mapping['group_name']!=='L'||$mapping['variant_2']!=='MIX'||(int)$mapping['page_to']!==40||(int)$mapping['copies']!==1||!is_file($mapping['file_path']))throw new RuntimeException('Mapping/PDF Mix 20 lembar belum siap: '.$sku);
        return $mapping;
    }

    private static function price(array $prices): int
    {
        $prices=array_unique(array_map(static fn($v)=>(int)round((float)$v),$prices));
        if(count($prices)!==1||reset($prices)<=0)throw new RuntimeException('Harga komponen tidak seragam atau tidak tersedia');
        return (int)reset($prices);
    }

    public static function shopee(string $code,array $catalog,array $mappings,int $stock): array
    {
        if($stock<0)throw new InvalidArgumentException('Stok tidak valid');
        $item=$catalog['item'];$data=$catalog['models'];$tiers=$data['tier_variation']??[];$models=$data['model']??[];
        if(($item['item_sku']??'')!==(self::PREFIXES[$code]??null)||count($tiers)!==2)throw new RuntimeException('Identitas/struktur produk Shopee berbeda');
        $designs=[];foreach($tiers[0]['option_list'] as $index=>$option)$designs[$index]=self::design($option['option']);
        $sizeIndices=[];$existingByIndex=[];$prices=[];$locations=[];
        foreach($tiers[1]['option_list'] as $index=>$option)if(preg_match('/\bMix\b/i',$option['option']))$sizeIndices[self::size($option['option'])]=$index;
        foreach($models as $model){
            $index=implode(':',$model['tier_index']);$existingByIndex[$index]=$model;
            $option=$tiers[1]['option_list'][$model['tier_index'][1]]['option'];
            if(preg_match('/\bMix\b/i',$option))continue;
            $size=self::size($option);$design=$designs[$model['tier_index'][0]];$prices[$design][$size][]=$model['price_info'][0]['original_price']??0;
            foreach($model['stock_info_v2']['seller_stock']??[] as $warehouse)$locations[$design][$size][(string)($warehouse['location_id']??'')]=true;
        }
        $changed=false;foreach(self::SIZES as $size=>$label)if(!isset($sizeIndices[$size])){$sizeIndices[$size]=count($tiers[1]['option_list']);$tiers[1]['option_list'][]=['option'=>$label];$changed=true;}
        $expected=[];$add=[];
        foreach($designs as $index=>$design)foreach(self::SIZES as $size=>$label){
            $mapping=self::mapping($mappings,$code,$design,$size);$sku=$mapping['sku_id'];$tierIndex=[$index,$sizeIndices[$size]];$expected[$sku]=$tierIndex;
            $existing=$existingByIndex[implode(':',$tierIndex)]??null;
            if($existing){if($existing['model_sku']!==$sku)throw new RuntimeException('Mix sudah ada dengan SKU berbeda: '.$sku);continue;}
            $warehouseIds=array_keys($locations[$design][$size]??[]);
            if(count($warehouseIds)!==1)throw new RuntimeException('Gudang sumber Shopee tidak tunggal');
            $warehouse=['stock'=>$stock];if($warehouseIds[0]!=='')$warehouse['location_id']=$warehouseIds[0];
            $add[]=['tier_index'=>$tierIndex,'original_price'=>self::price($prices[$design][$size]??[]),'model_sku'=>$sku,'seller_stock'=>[$warehouse]];
        }
        $cleanTiers=[];foreach($tiers as $tier){$options=[];foreach($tier['option_list'] as $option){$clean=['option'=>$option['option']];if(!empty($option['image']['image_id']))$clean['image']=['image_id'=>$option['image']['image_id']];$options[]=$clean;}$cleanTiers[]=['name'=>$tier['name'],'option_list'=>$options];}
        return ['expected'=>$expected,'add'=>$add,'tier_update'=>$changed?['item_id'=>(int)$item['item_id'],'tier_variation'=>$cleanTiers,'model_list'=>array_map(static fn($m)=>['model_id'=>$m['model_id'],'tier_index'=>$m['tier_index']],$models)]:null,'existing_ids'=>array_column($models,'model_id')];
    }

    public static function existingTikTokSku(array $sku): array
    {
        $out=['id'=>(string)$sku['id'],'seller_sku'=>(string)($sku['seller_sku']??''),'sales_attributes'=>[]];
        foreach($sku['sales_attributes']??[] as $attribute){$clean=array_intersect_key($attribute,array_flip(['id','name','value_id','value_name']));if(!empty($attribute['sku_img']['uri']))$clean['sku_img']=['uri'=>$attribute['sku_img']['uri']];$out['sales_attributes'][]=$clean;}
        // Omit price and inventory for existing SKUs: concurrent purchases must not be reset.
        foreach(['identifier_code','external_sku_id','pre_sale','combined_skus','sku_unit_count','list_price','sku_dimensions','sku_weight'] as $field)if(isset($sku[$field])&&$sku[$field]!==[]&&$sku[$field]!=='')$out[$field]=$sku[$field];
        return $out;
    }

    public static function tiktok(string $code,array $product,array $mappings,int $stock): array
    {
        if(!isset(self::PREFIXES[$code])||$stock<0)throw new InvalidArgumentException('Produk/stok di luar cakupan');
        $skus=$product['skus']??[];$bySku=[];$designs=[];$templates=[];$allTemplates=[];
        foreach($skus as $sku){
            $key=(string)($sku['seller_sku']??'');$bySku[$key]=$sku;
            if(count($sku['sales_attributes']??[])!==2||!str_starts_with($key,self::PREFIXES[$code]))throw new RuntimeException('Identitas/atribut SKU TikTok berbeda');
            $design=self::design($sku['sales_attributes'][0]['value_name']);$size=self::size($sku['sales_attributes'][1]['value_name']);$designs[$design]=true;
            if(preg_match('/\bMix\b/i',$sku['sales_attributes'][1]['value_name'])){
                if($key!==self::mapping($mappings,$code,$design,$size)['sku_id'])throw new RuntimeException('Mix TikTok sudah ada dengan SKU berbeda');
                continue;
            }
            $templates[$design][$size][]=$sku;$allTemplates[$size][]=$sku;
        }
        $add=[];$expected=[];
        foreach(array_keys($designs) as $design)foreach(self::SIZES as $size=>$label){
            $mapping=self::mapping($mappings,$code,$design,$size);$key=$mapping['sku_id'];$expected[]=$key;
            if(isset($bySku[$key]))continue;
            // Flower has incomplete legacy size combinations. Reuse this design's image,
            // and require a consistent price for the requested size across this product.
            $options=$templates[$design][$size]??$allTemplates[$size]??[];
            // A5 six-hole Mix uses the same paper, PDF and price as A5 twenty-hole.
            if(!$options&&$size==='A5H6')$options=$templates[$design]['A5']??$allTemplates['A5']??[];
            if(!$options)throw new RuntimeException('Ukuran sumber TikTok tidak tersedia: '.$size);
            $template=$options[0];$designTemplate=reset($templates[$design])[0]??null;
            if(!$designTemplate)throw new RuntimeException('Gambar desain TikTok tidak tersedia');
            $attributes=self::existingTikTokSku($template)['sales_attributes'];
            $attributes[0]=self::existingTikTokSku($designTemplate)['sales_attributes'][0];
            unset($attributes[1]['value_id'],$attributes[1]['sku_img']);$attributes[1]['value_name']=$label;
            $inventory=$template['inventory']??[];if(count($inventory)!==1||empty($inventory[0]['warehouse_id']))throw new RuntimeException('Gudang TikTok tidak tunggal');
            $new=['seller_sku'=>$key,'sales_attributes'=>$attributes,'price'=>['amount'=>(string)self::price(array_map(static fn($s)=>$s['price']['sale_price']??$s['price']['amount']??0,$options)),'currency'=>'IDR'],
                'inventory'=>[['warehouse_id'=>(string)$inventory[0]['warehouse_id'],'quantity'=>$stock]]];
            foreach(['sku_dimensions','sku_weight'] as $field)if(isset($template[$field]))$new[$field]=$template[$field];
            $add[]=$new;
        }
        return ['expected'=>$expected,'add'=>$add,'body'=>['save_mode'=>'LISTING','skus'=>[...array_map([self::class,'existingTikTokSku'],$skus),...$add]],'existing_ids'=>array_column($skus,'id')];
    }
}
